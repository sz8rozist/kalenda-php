<?php

declare(strict_types=1);

namespace App\Offering;

use App\Business\BusinessAccess;
use App\Business\BusinessMapper;
use App\Dto\Request\ServiceRequest;
use App\Entity\Business;
use App\Http\ApiException;
use App\Inventory\ServiceRecipes;
use App\Media\MediaService;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** Szolgáltatások: lista, létrehozás, módosítás, törlés / inaktiválás. (A recept – anyagszükséglet – a készlet-fázisban jön.) */
final class ServiceCatalog
{
    public function __construct(
        private readonly ServiceRepository $services,
        private readonly Connection $db,
        private readonly BusinessAccess $access,
        private readonly BusinessMapper $businessMapper,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
        private readonly ServiceRecipes $recipes,
        private readonly MediaService $media,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function list(int $businessId): array
    {
        $this->access->owned($businessId);
        $counts = $this->services->appointmentCounts($businessId);

        return array_map(
            static fn (array $row) => ServiceMapper::toArray($row, $counts[(int) $row['id']] ?? 0),
            $this->services->forBusiness($businessId),
        );
    }

    /**
     * @param list<string> $present
     *
     * @return array<string, mixed>
     */
    public function create(int $businessId, ServiceRequest $request, array $present): array
    {
        $business = $this->access->owned($businessId);
        $this->validate($request, $present);
        $this->ensureDepositAllowed($business, $request, $present);
        $this->plans->requireCapacity(
            $businessId,
            'services',
            $this->services->countForBusiness($businessId),
            'Elérted az előfizetési csomagod szolgáltatás-limitjét. Válts magasabb csomagra a további szolgáltatások felvételéhez.',
        );

        // A megadott mezők előznek az alapértékeknek (a `+` a bal oldali kulcsot tartja meg).
        $values = $this->fields($request, $present) + ['name' => (string) $request->name, 'duration_minutes' => 30, 'color' => '#10b981'];
        $this->ensureRentalValid($businessId, $values, $request);
        $stamp = $this->stamp();
        $id = $this->services->insert($businessId, $values, $stamp);

        // Foglalni csak munkatárshoz rendelt szolgáltatásra lehet. Szóló módban nincs hova hozzárendelni, ezért
        // automatikusan a tulajdonoshoz kötjük.
        if ($business->isSolo() && empty($values['is_rental'])) {
            $soloStaff = $this->db->fetchOne('SELECT id FROM staff WHERE business_id = ? ORDER BY id LIMIT 1', [$businessId]);
            if ($soloStaff !== false) {
                $this->db->insert('staff_services', ['staff_id' => $soloStaff, 'service_id' => $id, 'position' => 0, 'created_at' => $stamp, 'updated_at' => $stamp]);
            }
        }

        return ServiceMapper::toArray($this->find($businessId, $id));
    }

    /** @return array<string, mixed> */
    public function show(int $businessId, int $id): array
    {
        $this->access->owned($businessId);

        $service = $this->find($businessId, $id);

        // A recept és a fedezet csak a készletet tartalmazó csomagnál kerül a válaszba.
        return ServiceMapper::toArray($service, $this->services->appointmentCount($id)) + $this->recipes->extra($businessId, $service);
    }

    /**
     * @param list<string> $present
     *
     * @return array<string, mixed>
     */
    public function update(int $businessId, int $id, ServiceRequest $request, array $present): array
    {
        $business = $this->access->owned($businessId);
        $current = $this->find($businessId, $id);
        $this->validate($request, $present);
        $this->ensureDepositAllowed($business, $request, $present);

        $values = $this->fields($request, $present);
        $this->ensureRentalValid($businessId, $values + $current, $request);
        if ($values !== []) {
            $this->services->update($id, $values, $this->stamp());
        }

        return ServiceMapper::toArray($this->find($businessId, $id));
    }

    /**
     * Foglalással rendelkező szolgáltatás nem törölhető (a foglalások hivatkoznak rá) – ilyenkor inaktiváljuk.
     *
     * @return array{deleted: bool, message: string, data?: array<string, mixed>}
     */
    public function delete(int $businessId, int $id): array
    {
        $this->access->owned($businessId);
        $service = $this->find($businessId, $id);

        if ($this->services->isReferenced($id)) {
            $this->services->update($id, ['is_active' => 0], $this->stamp());

            return [
                'deleted' => false,
                'message' => 'A szolgáltatás foglalásokkal vagy alkalmakkal rendelkezik, ezért törlés helyett inaktiválva lett.',
                'data' => ServiceMapper::toArray($this->find($businessId, $id)),
            ];
        }
        $this->services->delete($id);
        $this->media->delete($service['image_path'] ?? null);

        return ['deleted' => true, 'message' => 'Szolgáltatás törölve.'];
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        return $this->services->find($businessId, $id)
            ?? throw ApiException::notFound(sprintf('No query results for model [App\\Models\\Service] %d', $id));
    }

    /**
     * A bérlés-szolgáltatás szabályai: csomag-funkció (rentals), nem lehet egyszerre csoportos, és a leghosszabb időtartam
     * nem lehet rövidebb a legkisebbnél.
     *
     * @param array<string, mixed> $service az érvényes (összefésült) értékek
     */
    private function ensureRentalValid(int $businessId, array $service, ServiceRequest $request): void
    {
        if ($request->isRental === true) {
            $this->plans->requireFeature($businessId, 'rentals');
        }
        if (empty($service['is_rental'])) {
            return;
        }
        if (!empty($service['is_group'])) {
            throw ApiException::field('is_rental', 'A szolgáltatás nem lehet egyszerre csoportos alkalom és bérlés.');
        }
        $max = $service['max_duration_minutes'] ?? null;
        if ($max !== null && (int) $max < (int) $service['duration_minutes']) {
            throw ApiException::field('max_duration_minutes', 'A leghosszabb időtartam nem lehet rövidebb a legkisebbnél.');
        }
    }

    /**
     * A százalékos előleghez a százalék megadása kötelező.
     *
     * @param list<string> $present
     */
    private function validate(ServiceRequest $request, array $present): void
    {
        if (in_array('deposit_type', $present, true) && $request->depositType === 'percentage'
            && (!in_array('deposit_percentage', $present, true) || $request->depositPercentage === null)) {
            throw ApiException::field('deposit_percentage', 'A százalékos előleghez a százalék megadása kötelező.');
        }
    }

    /**
     * Online előleg / teljes online fizetés csak akkor állítható be egy szolgáltatásra, ha a Stripe-fiók már fogadhat
     * pénzt – különben az ügyfél a foglaláskor futna hibába (ugyanaz a szabály, mint a vállalkozás-szintű beállításnál).
     *
     * @param list<string> $present
     */
    private function ensureDepositAllowed(Business $business, ServiceRequest $request, array $present): void
    {
        $type = in_array('deposit_type', $present, true) ? $request->depositType : null;
        if ($type !== 'percentage' && $type !== 'full') {
            return;
        }
        if (!$this->plans->billingIsLive() || !$this->businessMapper->canAcceptOnlinePayments($business)) {
            throw ApiException::field('deposit_type', $this->plans->billingIsLive()
                ? 'Az online előleg bekapcsolásához előbb kösd össze a Stripe-fiókodat.'
                : 'Az online előleg/fizetés jelenleg nem elérhető.');
        }
    }

    /**
     * A kérésben megadott mezők oszlop-értékei.
     *
     * @param list<string> $present
     *
     * @return array<string, mixed>
     */
    private function fields(ServiceRequest $r, array $present): array
    {
        $given = static fn (string $f): bool => in_array($f, $present, true);
        $v = [];
        if ($r->name !== null) {
            $v['name'] = $r->name;
        }
        if ($given('description')) {
            $v['description'] = $r->description;
        }
        if ($r->durationMinutes !== null) {
            $v['duration_minutes'] = $r->durationMinutes;
        }
        if ($given('price_huf')) {
            $v['price_huf'] = $r->priceHuf;
        }
        if ($r->color !== null) {
            $v['color'] = $r->color;
        }
        // A pufferidők null helyett 0-t kapnak (a foglalhatóság-számítás így várja).
        if ($given('buffer_time_before')) {
            $v['buffer_time_before'] = $r->bufferTimeBefore ?? 0;
        }
        if ($given('buffer_time_after')) {
            $v['buffer_time_after'] = $r->bufferTimeAfter ?? 0;
        }
        foreach (['is_active' => $r->isActive, 'is_group' => $r->isGroup, 'is_rental' => $r->isRental] as $column => $flag) {
            if ($flag !== null) {
                $v[$column] = (int) $flag;
            }
        }
        if ($given('max_duration_minutes')) {
            $v['max_duration_minutes'] = $r->maxDurationMinutes;
        }
        if ($given('duration_step_minutes')) {
            $v['duration_step_minutes'] = $r->durationStepMinutes;
        }
        if ($given('deposit_type')) {
            // Üres = a vállalkozás alapbeállítása érvényes; százalék csak "percentage" módnál tárolódik.
            $v['deposit_type'] = $r->depositType;
            $v['deposit_percentage'] = $r->depositType === 'percentage' && $given('deposit_percentage') ? $r->depositPercentage : null;
        }

        return $v;
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
