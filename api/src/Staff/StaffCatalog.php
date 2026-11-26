<?php

declare(strict_types=1);

namespace App\Staff;

use App\Business\BusinessAccess;
use App\Dto\Request\StaffHoursRequest;
use App\Dto\Request\StaffHourRow;
use App\Dto\Request\StaffRequest;
use App\Dto\Request\StaffServicesRequest;
use App\Http\ApiException;
use App\Http\Fields;
use App\Offering\ServiceRepository;
use App\Subscription\Plans;
use Psr\Clock\ClockInterface;

/** Munkatársak: adatok, munkaidő, végzett szolgáltatások, alkalmazotti fiók. */
final class StaffCatalog
{
    public function __construct(
        private readonly StaffRepository $staff,
        private readonly ServiceRepository $services,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly StaffManagement $management,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function list(int $businessId): array
    {
        $this->access->owned($businessId);
        $rows = $this->staff->forBusiness($businessId);
        $serviceIds = $this->staff->serviceIds(array_map(static fn (array $r) => (int) $r['id'], $rows));
        $counts = $this->staff->appointmentCounts($businessId, $this->clock->now()->format('Y-m-d H:i:s'));

        return array_map(
            static fn (array $r) => StaffMapper::toArray($r, $serviceIds[(int) $r['id']] ?? [], $counts[(int) $r['id']] ?? ['total' => 0, 'upcoming' => 0]),
            $rows,
        );
    }

    /**
     * @param list<string> $present
     *
     * @return array<string, mixed>
     */
    public function create(int $businessId, StaffRequest $request, array $present): array
    {
        $this->access->owned($businessId);
        $resource = $request->kind === 'resource';
        if ($resource) {
            // A pálya / terem nem munkatárs: nem számít a munkatársi limitbe, de külön csomag-funkció (rentals).
            $this->plans->requireFeature($businessId, 'rentals');
        } else {
            $this->plans->requireCapacity(
                $businessId,
                'staff',
                $this->staff->countByKind($businessId, 'person'),
                'Elérted az előfizetési csomagod munkatárs-limitjét. Válts magasabb csomagra a további munkatársak felvételéhez.',
            );
        }

        // A megadott mezők előznek az alapértékeknek (a `+` a bal oldali kulcsot tartja meg).
        $values = $this->fields($request, $present) + ['name' => (string) $request->name, 'color' => '#3b82f6', 'kind' => $resource ? 'resource' : 'person'];
        $id = $this->management->create($businessId, $values);

        return StaffMapper::toArray($this->find($businessId, $id), []);
    }

    /** @return array<string, mixed> */
    public function show(int $businessId, int $id): array
    {
        $this->access->owned($businessId);

        return StaffMapper::toArray($this->find($businessId, $id), $this->staff->currentServiceIds($id));
    }

    /**
     * @param list<string> $present
     *
     * @return array<string, mixed>
     */
    public function update(int $businessId, int $id, StaffRequest $request, array $present): array
    {
        $this->access->owned($businessId);
        $this->find($businessId, $id);
        $values = $this->fields($request, $present);
        if ($values !== []) {
            $this->staff->update($id, $values, $this->stamp());
        }

        return StaffMapper::toArray($this->find($businessId, $id), $this->staff->currentServiceIds($id));
    }

    /** Törlés a foglalásaival együtt. @return array{deleted_appointments: int, notified_customers: int} */
    public function delete(int $businessId, int $id): array
    {
        $this->access->owned($businessId);

        return $this->management->delete($this->find($businessId, $id));
    }

    // ─── Munkaidő ────────────────────────────────────────────

    /** @return list<array<string, mixed>> */
    public function hours(int $businessId, int $id): array
    {
        $this->access->owned($businessId);
        $this->find($businessId, $id);
        $this->management->ensureHours($businessId, $id);

        return array_map(StaffMapper::hour(...), $this->staff->hours($id));
    }

    /** @return list<array<string, mixed>> */
    public function updateHours(int $businessId, int $id, StaffHoursRequest $request): array
    {
        $this->access->owned($businessId);
        $this->find($businessId, $id);

        /** @var list<StaffHourRow> $rows */
        $rows = array_values($request->hours ?? []);
        $days = [];
        foreach ($rows as $i => $row) {
            if (isset($days[$row->dayOfWeek])) {
                throw ApiException::field("hours.{$i}.day_of_week", 'Ez a nap már szerepel a listában.');
            }
            $days[$row->dayOfWeek] = true;
            if (!$row->isDayOff && ($row->startAt === null || $row->endAt === null || strcmp($row->endAt, $row->startAt) <= 0)) {
                throw ApiException::field("hours.{$i}.end_at", 'Munkanapon a kezdés és a befejezés is kötelező, és a befejezés a kezdés után legyen.');
            }
        }

        $stamp = $this->stamp();
        foreach ($rows as $row) {
            $off = (bool) $row->isDayOff;
            $this->staff->saveHour($id, (int) $row->dayOfWeek, $off ? '00:00:00' : $row->startAt . ':00', $off ? '00:00:00' : $row->endAt . ':00', $off, $stamp);
        }

        return array_map(StaffMapper::hour(...), $this->staff->hours($id));
    }

    // ─── Végzett szolgáltatások ──────────────────────────────

    /** @return array<string, mixed> */
    public function updateServices(int $businessId, int $id, StaffServicesRequest $request): array
    {
        $this->access->owned($businessId);
        $row = $this->find($businessId, $id);

        $serviceIds = array_values($request->serviceIds ?? []);
        foreach ($serviceIds as $i => $serviceId) {
            if (!$this->services->existsInBusiness((int) $serviceId, $businessId)) {
                throw ApiException::field("service_ids.{$i}", 'A kiválasztott szolgáltatás érvénytelen.');
            }
        }
        $this->staff->syncServices($id, array_map('intval', $serviceIds), $this->stamp());

        return StaffMapper::toArray($row, $this->staff->currentServiceIds($id));
    }

    // ─── Alkalmazotti fiók ───────────────────────────────────

    /** Fiók létrehozása + meghívó (jelszóbeállító) levél. @return array<string, mixed> */
    public function invite(int $businessId, int $id): array
    {
        $this->access->owned($businessId);
        $this->management->invite($this->find($businessId, $id));

        return StaffMapper::toArray($this->find($businessId, $id), $this->staff->currentServiceIds($id));
    }

    /** A bejelentkezés megszüntetése – a munkatárs profilja megmarad. @return array<string, mixed> */
    public function revokeAccess(int $businessId, int $id): array
    {
        $this->access->owned($businessId);
        $this->management->revokeAccess($this->find($businessId, $id));

        return StaffMapper::toArray($this->find($businessId, $id), $this->staff->currentServiceIds($id));
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        return $this->staff->find($businessId, $id)
            ?? throw ApiException::notFound(sprintf('No query results for model [App\\Models\\Staff] %d', $id));
    }

    /**
     * @param list<string> $present
     *
     * @return array<string, mixed>
     */
    private function fields(StaffRequest $r, array $present): array
    {
        $given = static fn (string $f): bool => in_array($f, $present, true);
        $v = [];
        if ($r->name !== null) {
            $v['name'] = $r->name;
        }
        if ($given('email')) {
            $v['email'] = $r->email;
        }
        if ($given('phone')) {
            $v['phone'] = $r->phone;
        }
        if ($given('bio')) {
            $v['bio'] = $r->bio;
        }
        if ($r->color !== null) {
            $v['color'] = $r->color;
        }
        if ($r->isActive !== null) {
            $v['is_active'] = (int) $r->isActive;
        }

        return $v;
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
