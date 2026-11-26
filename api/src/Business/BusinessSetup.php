<?php

declare(strict_types=1);

namespace App\Business;

use App\Dto\Request\BusinessServiceRow;
use App\Dto\Request\BusinessStaffRow;
use App\Dto\Request\CreateBusinessRequest;
use App\Entity\Business;
use App\Entity\BusinessHour;
use App\Entity\User;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Új vállalkozás indítása (onboarding varázsló) – a Laravel BusinessSetupService. Minden EGYETLEN tranzakcióban jön
 * létre: amíg a varázsló végére nem ér a felhasználó, a fiókjához semmi nem tartozik, így egy félig regisztrált fiók
 * biztonságosan törölhető (DELETE /me/registration).
 *
 * Átmeneti: a szolgáltatás- és munkatárs-sorok közvetlen beszúrással készülnek, amíg a 2. fázis meg nem hozza az entitásaikat.
 */
final class BusinessSetup
{
    public const PALETTE = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4'];

    /** H–P 9–17, Szo 9–13, V zárva (0 = vasárnap). */
    private const DEFAULT_SCHEDULE = [
        0 => null,
        1 => ['09:00:00', '17:00:00'],
        2 => ['09:00:00', '17:00:00'],
        3 => ['09:00:00', '17:00:00'],
        4 => ['09:00:00', '17:00:00'],
        5 => ['09:00:00', '17:00:00'],
        6 => ['09:00:00', '13:00:00'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    public function create(User $user, CreateBusinessRequest $request): Business
    {
        return $this->em->wrapInTransaction(function () use ($user, $request): Business {
            $now = \DateTimeImmutable::createFromInterface($this->clock->now());
            $name = (string) $request->name;

            // Nincs külön kapcsolattartó-email a varázslóban: a fiók-email szinte mindig ugyanaz lenne; az adatlapon
            // bármikor módosítható.
            $business = new Business((int) $user->getId(), $name, self::slug($name) . '-' . self::randomAlphanumeric(6), $user->getEmail(), $now);
            $business->setPhone(self::blankToNull($request->phone))
                ->setAddress(self::blankToNull($request->address))
                ->setCity(self::blankToNull($request->city))
                ->setTimezone((string) $request->timezone)
                ->setSolo((bool) $request->isSolo);
            $this->em->persist($business);
            $this->em->flush();
            $businessId = (int) $business->getId();
            $stamp = $now->format('Y-m-d H:i:s');

            // 14 napos próbaidő (a mai nappal együtt)
            $this->db->insert('subscriptions', [
                'uuid' => Uuid::v4()->toRfc4122(),
                'business_id' => $businessId,
                'plan' => 'trial',
                'status' => 'active',
                'trial_ends_at' => $now->modify('+' . (Plans::TRIAL_DAYS - 1) . ' days')->format('Y-m-d'),
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);

            // Alapértelmezett nyitvatartás – a varázsló nem kérdezi, később módosítható.
            $hours = [];
            foreach (self::DEFAULT_SCHEDULE as $day => $schedule) {
                $hour = new BusinessHour($businessId, $day, $now);
                $hour->set($schedule[0] ?? '00:00:00', $schedule[1] ?? '00:00:00', $schedule === null, $now);
                $this->em->persist($hour);
                $hours[] = $hour;
            }
            $this->em->flush();

            // A tulajdonosnak MINDIG létrejön a saját, foglalható munkatárs-rekordja (szóló módban a felület nem beszél
            // róla). A user_id szándékosan üres: az a korlátozott alkalmazotti fiókokat jelöli.
            $staffIds = [$this->insertStaff($businessId, $user->getName(), $user->getEmail(), self::PALETTE[0], $stamp)];

            /** @var list<BusinessServiceRow> $serviceRows */
            $serviceRows = $request->services ?? [];
            $serviceIds = [];
            foreach (array_values($serviceRows) as $i => $row) {
                $this->db->insert('services', [
                    'uuid' => Uuid::v4()->toRfc4122(),
                    'business_id' => $businessId,
                    'name' => $row->name,
                    'duration_minutes' => $row->durationMinutes,
                    'price_huf' => $row->priceHuf,
                    'color' => self::PALETTE[$i % count(self::PALETTE)],
                    'created_at' => $stamp,
                    'updated_at' => $stamp,
                ]);
                $serviceIds[] = (int) $this->db->lastInsertId();
            }

            // Munkatársak (csak csapat módban, opcionális)
            if (!$business->isSolo()) {
                /** @var list<BusinessStaffRow> $staffRows */
                $staffRows = $request->staff ?? [];
                foreach (array_values($staffRows) as $i => $row) {
                    $staffIds[] = $this->insertStaff(
                        $businessId,
                        (string) $row->name,
                        self::blankToNull($row->email),
                        self::PALETTE[($i + 1) % count(self::PALETTE)],
                        $stamp,
                    );
                }
            }

            // Mindegyik munkatárs a nyitvatartást kapja munkaidőnek (különben nem lenne foglalható), és az összes szolgáltatást végzi.
            foreach ($staffIds as $staffId) {
                foreach ($hours as $hour) {
                    $this->db->insert('staff_hours', [
                        'uuid' => Uuid::v4()->toRfc4122(),
                        'staff_id' => $staffId,
                        'day_of_week' => $hour->getDayOfWeek(),
                        'start_at' => $hour->isClosed() ? '00:00:00' : $hour->getOpenAt(),
                        'end_at' => $hour->isClosed() ? '00:00:00' : $hour->getCloseAt(),
                        'is_day_off' => (int) $hour->isClosed(),
                        'created_at' => $stamp,
                        'updated_at' => $stamp,
                    ]);
                }
                foreach ($serviceIds as $position => $serviceId) {
                    $this->db->insert('staff_services', [
                        'staff_id' => $staffId,
                        'service_id' => $serviceId,
                        'position' => $position,
                        'created_at' => $stamp,
                        'updated_at' => $stamp,
                    ]);
                }
            }

            $this->assignRole((int) $user->getId(), 'owner');

            return $business;
        });
    }

    private function insertStaff(int $businessId, string $name, ?string $email, string $color, string $stamp): int
    {
        $this->db->insert('staff', [
            'uuid' => Uuid::v4()->toRfc4122(),
            'business_id' => $businessId,
            'name' => $name,
            'email' => $email,
            'color' => $color,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /** Spatie `$user->assignRole(…)` – ha már megvan, nincs teendő. */
    private function assignRole(int $userId, string $roleName): void
    {
        $roleId = $this->db->fetchOne('SELECT id FROM roles WHERE name = ? AND guard_name = ?', [$roleName, 'web']);
        if ($roleId === false) {
            $stamp = $this->clock->now()->format('Y-m-d H:i:s');
            $this->db->insert('roles', ['name' => $roleName, 'guard_name' => 'web', 'created_at' => $stamp, 'updated_at' => $stamp]);
            $roleId = $this->db->lastInsertId();
        }
        $this->db->executeStatement(
            'INSERT IGNORE INTO model_has_roles (role_id, model_type, model_id) VALUES (?, ?, ?)',
            [$roleId, User::MORPH_TYPE, $userId],
        );
    }

    /** ASCII-re írt, kisbetűs, kötőjeles azonosító ("Szép Hajú Szalon" → "szep-haju-szalon"). */
    public static function slug(string $value): string
    {
        $ascii = transliterator_transliterate('NFD; [:Nonspacing Mark:] Remove; NFC; Lower()', str_replace('@', '-at-', $value)) ?: $value;
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');

        return $slug;
    }

    private static function randomAlphanumeric(int $length): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $text = '';
        for ($i = 0; $i < $length; ++$i) {
            $text .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $text;
    }

    private static function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }
}
