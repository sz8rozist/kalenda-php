<?php

declare(strict_types=1);

namespace App\Staff;

use App\Auth\PasswordResets;
use App\Auth\UserAccounts;
use App\Booking\AppointmentMails;
use App\Business\Roles;
use App\Entity\User;
use App\Media\MediaService;
use App\Http\ApiException;
use App\Repository\UserRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Uid\Uuid;

/** Munkatársak felvétele, törlése és alkalmazotti fiókjaik kezelése (a Laravel StaffService). */
final class StaffManagement
{
    public function __construct(
        private readonly StaffRepository $staff,
        private readonly Connection $db,
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly UserAccounts $accounts,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly PasswordResets $passwordResets,
        private readonly Roles $roles,
        private readonly ClockInterface $clock,
        private readonly AppointmentMails $mails,
        private readonly MediaService $media,
    ) {
    }

    /**
     * Új munkatárs – a nyitvatartást kapja munkaidőnek, különben "nincs beállított munkaideje" miatt nem lehetne hozzá foglalni.
     *
     * @param array<string, mixed> $values
     */
    public function create(int $businessId, array $values): int
    {
        return $this->db->transactional(function () use ($businessId, $values): int {
            $id = $this->staff->insert($businessId, $values, $this->stamp());
            $this->applyBusinessHours($businessId, $id);

            return $id;
        });
    }

    /**
     * A régebben felvett munkatársaknak még nem biztos, hogy van munkaidő-rekordjuk (a régi felület csak a
     * munkaidő-oldal első megnyitásakor hozta létre).
     */
    public function ensureHours(int $businessId, int $staffId): void
    {
        if (!$this->staff->hasHours($staffId)) {
            $this->applyBusinessHours($businessId, $staffId);
        }
    }

    /** A nyitvatartás másolása munkaidőként egy munkatársnak. */
    public function applyBusinessHours(int $businessId, int $staffId): void
    {
        $stamp = $this->stamp();
        foreach ($this->db->fetchAllAssociative('SELECT * FROM business_hours WHERE business_id = ? ORDER BY day_of_week', [$businessId]) as $hour) {
            $closed = (bool) $hour['is_closed'];
            $this->db->insert('staff_hours', [
                'uuid' => Uuid::v4()->toRfc4122(),
                'staff_id' => $staffId,
                'day_of_week' => $hour['day_of_week'],
                'start_at' => $closed ? '00:00:00' : $hour['open_at'],
                'end_at' => $closed ? '00:00:00' : $hour['close_at'],
                'is_day_off' => (int) $closed,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);
        }
    }

    /**
     * Munkatárs törlése MINDEN hozzá kapcsolódó rekorddal együtt – egy tranzakcióban.
     *
     * Az élő, jövőbeli foglalások ügyfelei lemondó értesítőt kapnak (a `notified_customers` a kiment levelek száma).
     *
     * @param array<string, mixed> $staff
     *
     * @return array{deleted_appointments: int, notified_customers: int}
     */
    public function delete(array $staff): array
    {
        $businessId = (int) $staff['business_id'];
        $staffId = (int) $staff['id'];

        // Az utolsó munkatárs nem törölhető: rá lehet foglalni – nélküle a foglalási oldal használhatatlan lenne.
        if ($staff['kind'] !== 'resource' && $this->staff->countByKind($businessId, 'person') <= 1) {
            throw ApiException::field('staff', 'Az utolsó munkatárs nem törölhető – nélküle nem lehetne hozzátok foglalni. Ha egyedül dolgozol, válts szóló módra.');
        }

        // 1. Élő, jövőbeli foglalások ügyfeleinek lemondó értesítő – előbb, mert utána a foglalás már nem létezik.
        $notified = 0;
        foreach ($this->staff->upcomingLiveAppointments($staffId, $this->stamp()) as $appointment) {
            if ($this->mails->sendCancelled($appointment)) {
                ++$notified;
            }
        }

        $loginUserId = $staff['user_id'] === null ? null : (int) $staff['user_id'];
        // 2. Kaszkád törlés – mind vagy semmi.
        $deleted = $this->db->transactional(fn (): int => $this->staff->deleteCascade($staffId));

        // Az alkalmazotti fiók a profil nélkül használhatatlan. Vállalkozás-tulajdonos fiókot viszont sosem törlünk.
        if ($loginUserId !== null && $this->db->fetchOne('SELECT 1 FROM businesses WHERE user_id = ? LIMIT 1', [$loginUserId]) === false) {
            $this->em->clear();
            $this->accounts->delete($loginUserId);
        }

        $this->media->delete($staff['photo_path'] ?? null);

        return ['deleted_appointments' => $deleted, 'notified_customers' => $notified];
    }

    /**
     * Alkalmazotti bejelentkezési fiók + meghívó. A fiók véletlen, senki által nem ismert jelszóval jön létre;
     * az elsőt a jelszó-visszaállító levél linkjén az alkalmazott maga állítja be.
     *
     * @param array<string, mixed> $staff
     */
    public function invite(array $staff): void
    {
        $email = (string) ($staff['email'] ?? '');
        $error = match (true) {
            $staff['user_id'] !== null => 'Ennek a munkatársnak már van fiókja.',
            $email === '' => 'Adj meg e-mail címet a munkatársnak, mielőtt fiókot hoznál létre neki.',
            $this->users->emailTaken($email) => 'Ezzel az e-mail címmel már létezik felhasználói fiók a rendszerben.',
            default => null,
        };
        if ($error !== null) {
            throw ApiException::field('staff', $error);
        }

        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        $user = (new User())->setName((string) $staff['name'])->setEmail($email)->setCreatedAt($now)->setUpdatedAt($now);
        $user->setPassword($this->hasher->hashPassword($user, bin2hex(random_bytes(20))));
        $this->em->persist($user);
        $this->em->flush();

        $this->roles->assign((int) $user->getId(), Roles::STAFF);
        $this->staff->update((int) $staff['id'], ['user_id' => $user->getId()], $this->stamp());

        $businessName = (string) $this->db->fetchOne('SELECT name FROM businesses WHERE id = ?', [$staff['business_id']]);
        $this->passwordResets->sendLink($email, $businessName);
    }

    /**
     * A bejelentkezés megszüntetése – a munkatárs profilja és foglalásai megmaradnak.
     *
     * @param array<string, mixed> $staff
     */
    public function revokeAccess(array $staff): void
    {
        if ($staff['user_id'] === null) {
            return;
        }
        $userId = (int) $staff['user_id'];
        $this->staff->update((int) $staff['id'], ['user_id' => null], $this->stamp());
        $this->em->clear();
        $this->accounts->delete($userId);
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
