<?php

declare(strict_types=1);

namespace App\Business;

use App\Dto\Request\BusinessModeRequest;
use App\Dto\Request\BusinessPolicyRequest;
use App\Dto\Request\CreateBusinessRequest;
use App\Dto\Request\UpdateBusinessRequest;
use App\Http\ApiException;
use App\Repository\BusinessRepository;
use App\Security\CurrentUser;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** A vállalkozás indítása, adatlapja, üzemmódja és lemondási szabályai. */
final class BusinessService
{
    public function __construct(
        private readonly BusinessRepository $businesses,
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly CurrentUser $currentUser,
        private readonly BusinessAccess $access,
        private readonly BusinessSetup $setup,
        private readonly BusinessMapper $mapper,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Onboarding: új vállalkozás szolgáltatásokkal, (opcionálisan) munkatársakkal. @return array<string, mixed> */
    public function create(CreateBusinessRequest $request): array
    {
        // BusinessPolicy::create – egy fiókhoz egy vállalkozás, alkalmazotti fiók nem indíthat.
        $user = $this->currentUser->user();
        $userId = (int) $user->getId();
        if ($this->businesses->existsByUserId($userId) || $this->db->fetchOne('SELECT 1 FROM staff WHERE user_id = ? LIMIT 1', [$userId])) {
            throw ApiException::forbidden('Ezzel a fiókkal nem indítható új vállalkozás: már tartozik hozzá egy, vagy alkalmazotti fiók.');
        }

        return $this->mapper->build($this->setup->create($user, $request));
    }

    /** @return array<string, mixed> */
    public function show(int $businessId): array
    {
        return $this->mapper->build($this->access->owned($businessId));
    }

    /**
     * Az adatlap (név, elérhetőség, időzóna, leírás).
     *
     * @param list<string> $present a kérés törzsében megadott mezők (az elmaradt mező változatlan, a null törli)
     *
     * @return array<string, mixed>
     */
    public function update(int $businessId, UpdateBusinessRequest $request, array $present): array
    {
        $business = $this->access->owned($businessId);
        $given = static fn (string $field): bool => in_array($field, $present, true);

        if ($given('name') && $request->name !== null) {
            $business->setName($request->name);
        }
        if ($given('email') && $request->email !== null) {
            $business->setEmail($request->email);
        }
        if ($given('phone')) {
            $business->setPhone(self::blankToNull($request->phone));
        }
        if ($given('address')) {
            $business->setAddress(self::blankToNull($request->address));
        }
        if ($given('city')) {
            $business->setCity(self::blankToNull($request->city));
        }
        if ($given('timezone') && $request->timezone !== null) {
            $business->setTimezone($request->timezone);
        }
        if ($given('description')) {
            $business->setDescription(self::blankToNull($request->description));
        }
        $business->touch(\DateTimeImmutable::createFromInterface($this->clock->now()));
        $this->em->flush();

        return $this->mapper->build($business);
    }

    /** @return array<string, mixed> */
    public function updateMode(int $businessId, BusinessModeRequest $request): array
    {
        $business = $this->access->owned($businessId);
        $isSolo = (bool) $request->isSolo;

        // Csapat → szóló csak akkor, ha tényleg egy ember maradt – különben a többi munkatárs foglalásai/munkaideje
        // némán eltűnnének a felületről. Szóló → csapat: nincs teendő, a rejtett munkatárs lesz az első.
        $count = (int) $this->db->fetchOne("SELECT COUNT(*) FROM staff WHERE business_id = ? AND kind = 'person'", [$businessId]);
        if ($isSolo && $count > 1) {
            throw ApiException::field('is_solo', sprintf('Szóló módra váltáshoz előbb töröld a többi munkatársat – jelenleg %d munkatárs van felvéve.', $count));
        }

        $business->setSolo($isSolo)->touch(\DateTimeImmutable::createFromInterface($this->clock->now()));
        $this->em->flush();

        return $this->mapper->build($business);
    }

    /**
     * @param bool $noShowThresholdGiven a törzs tartalmazta-e a no_show_threshold mezőt (null = kikapcsolva)
     *
     * @return array<string, mixed>
     */
    public function updatePolicy(int $businessId, BusinessPolicyRequest $request, bool $noShowThresholdGiven): array
    {
        $business = $this->access->owned($businessId);

        // A no-show védelem BEKAPCSOLÁSA csomaghoz kötött – kikapcsolni viszont bármikor lehet, nehogy egy downgrade
        // után beragadjon a beállítás.
        if ($noShowThresholdGiven && $request->noShowThreshold !== null && !$this->plans->hasFeature($businessId, 'no_show_protection')) {
            $plan = Plans::cheapestPlanWith('no_show_protection');
            throw ApiException::field('no_show_threshold', sprintf('A no-show védelem a(z) %s csomagtól érhető el.', $plan !== null ? Plans::name($plan) : 'magasabb'));
        }

        $business->setCancellationDeadlineHours((int) $request->cancellationDeadlineHours)
            ->setAllowCustomerReschedule((bool) $request->allowCustomerReschedule);
        if ($noShowThresholdGiven) {
            $business->setNoShowThreshold($request->noShowThreshold);
        }
        if ($request->noShowDepositPercentage !== null) {
            $business->setNoShowDepositPercentage($request->noShowDepositPercentage);
        }
        $business->touch(\DateTimeImmutable::createFromInterface($this->clock->now()));
        $this->em->flush();

        return $this->mapper->build($business);
    }

    private static function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }
}
