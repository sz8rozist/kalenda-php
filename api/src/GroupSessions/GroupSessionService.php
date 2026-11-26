<?php

declare(strict_types=1);

namespace App\GroupSessions;

use App\Booking\AppointmentBooking;
use App\Booking\AppointmentMails;
use App\Booking\AppointmentRepository;
use App\Booking\Availability;
use App\Business\BusinessAccess;
use App\Dto\Request\GroupSessionAttendeeRequest;
use App\Dto\Request\GroupSessionCreateRequest;
use App\Dto\Request\GroupSessionUpdateRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Offering\ServiceRepository;
use App\Staff\StaffRepository;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Csoportos (férőhelyes) alkalmak a vállalkozó felületén: lista, létrehozás (ismétlődéssel), módosítás, lemondás, jelentkező
 * felvétele (csomag: group_sessions). A jelentkezés egy sima foglalás (appointments.group_session_id); a foglalt helyek a
 * pending + confirmed jelentkezések. A nyilvános jelentkezés a PublicBookingService-ben van (ugyanaz a zárolás és szabály).
 */
final class GroupSessionService
{
    private const DEFAULT_RANGE_DAYS = 90;

    public function __construct(
        private readonly GroupSessionRepository $sessions,
        private readonly AppointmentRepository $appointments,
        private readonly ServiceRepository $services,
        private readonly StaffRepository $staff,
        private readonly Availability $availability,
        private readonly AppointmentBooking $booking,
        private readonly AppointmentMails $mails,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * A lista: alapból a mai naptól 90 napra előre; a from / to szűkíti vagy tágítja.
     *
     * @return array{content: list<array<string, mixed>>, page: array<string, int>}
     */
    public function list(int $businessId, ?string $from, ?string $to, ?string $status, int $page, int $size): array
    {
        $this->authorize($businessId);
        $size = max(1, min(100, $size));
        $page = max(0, $page);
        $start = new \DateTimeImmutable($from ?? $this->clock->now()->format('Y-m-d'));
        $end = new \DateTimeImmutable($to ?? $start->modify('+' . self::DEFAULT_RANGE_DAYS . ' days')->format('Y-m-d'));

        $result = $this->sessions->search($businessId, $start->format('Y-m-d 00:00:00'), $end->modify('+1 day')->format('Y-m-d 00:00:00'), $status, $size, $page * $size);
        $booked = $this->sessions->activeCounts(array_map(static fn (array $g) => (int) $g['id'], $result['rows']));

        return [
            'content' => array_map(fn (array $g) => $this->present($g, $booked[(int) $g['id']] ?? 0), $result['rows']),
            'page' => ['size' => $size, 'number' => $page, 'totalElements' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)],
        ];
    }

    /** @return array<string, mixed> */
    public function show(int $businessId, int $id): array
    {
        $this->authorize($businessId);

        return $this->presentDetailed($this->find($businessId, $id));
    }

    /**
     * Létrehozás; repeatWeeks > 0 esetén hetente ismétlődő alkalmakkal. Bármelyik ütközése esetén egyik sem jön létre.
     *
     * @return list<array<string, mixed>>
     */
    public function create(int $businessId, GroupSessionCreateRequest $request): array
    {
        $this->authorize($businessId);
        $service = $this->services->find($businessId, (int) $request->serviceId);
        if ($service === null || !$service['is_active']) {
            throw ApiException::field('service_id', 'A kiválasztott szolgáltatás érvénytelen.');
        }
        if (!$service['is_group']) {
            throw ApiException::field('service_id', 'Csak csoportos szolgáltatásra hozható létre alkalom – jelöld meg a szolgáltatást csoportosként.');
        }
        $staff = $this->staff->find($businessId, (int) $request->staffId);
        if ($staff === null || !$staff['is_active']) {
            throw ApiException::field('staff_id', 'A kiválasztott oktató érvénytelen.');
        }
        if ($staff['kind'] === 'resource') {
            throw ApiException::field('staff_id', 'Csoportos alkalmat személy (oktató) tarthat, pálya / terem nem.');
        }
        if (!in_array((int) $service['id'], $this->staff->currentServiceIds((int) $staff['id']), true)) {
            throw ApiException::field('staff_id', 'Ez a munkatárs nem végzi ezt a szolgáltatást.');
        }

        $first = (new \DateTimeImmutable((string) $request->date?->format('Y-m-d')))->modify((string) $request->time);
        if ($first <= $this->clock->now()) {
            throw ApiException::field('date', 'Az alkalom kezdete nem lehet múltbeli.');
        }
        $repeats = $request->repeatWeeks ?? 0;
        $notes = $request->notes === null || trim($request->notes) === '' ? null : trim($request->notes);
        $stamp = $this->stamp();

        return $this->db->transactional(function () use ($businessId, $request, $service, $staff, $first, $repeats, $notes, $stamp): array {
            // Az oktató sorának zárolása: két egyidejű létrehozás ne vihessen egymásra alkalmakat.
            $this->appointments->lockStaff((int) $staff['id']);

            $created = [];
            for ($i = 0; $i <= $repeats; ++$i) {
                $startsAt = $first->modify("+{$i} weeks");
                $endsAt = $startsAt->modify('+' . (int) $service['duration_minutes'] . ' minutes');
                $this->ensureFree($staff, $startsAt, $endsAt, null);
                $created[] = $this->sessions->insert($businessId, [
                    'service_id' => $service['id'], 'staff_id' => $staff['id'],
                    'starts_at' => $startsAt->format('Y-m-d H:i:s'), 'ends_at' => $endsAt->format('Y-m-d H:i:s'),
                    'capacity' => $request->capacity, 'price_huf' => $request->priceHuf, 'notes' => $notes,
                ], $stamp);
            }

            return array_map(fn (int $id) => $this->present($this->sessions->find($businessId, $id) ?? [], 0), $created);
        });
    }

    /**
     * @param list<string> $present a törzsben megadott mezők
     *
     * @return array<string, mixed>
     */
    public function update(int $businessId, int $id, GroupSessionUpdateRequest $request, array $present): array
    {
        $this->authorize($businessId);
        $this->find($businessId, $id);
        $given = static fn (string $f): bool => in_array($f, $present, true);

        $this->db->transactional(function () use ($businessId, $id, $request, $given): void {
            $session = $this->sessions->findForUpdate($id) ?? throw ApiException::notFound();
            $this->ensureScheduled($session);
            $booked = $this->sessions->countActive($id);
            $values = [];

            if ($given('capacity') && $request->capacity !== null) {
                if ($request->capacity < $booked) {
                    throw ApiException::field('capacity', sprintf('A férőhely nem lehet kevesebb a jelentkezők számánál (%d).', $booked));
                }
                $values['capacity'] = $request->capacity;
            }
            if ($given('price_huf')) {
                $values['price_huf'] = $request->priceHuf;
            }
            if ($given('notes')) {
                $values['notes'] = $request->notes === null || trim($request->notes) === '' ? null : trim($request->notes);
            }
            if ($given('date') || $given('time')) {
                if ($request->date === null || $request->time === null) {
                    throw ApiException::field($request->date === null ? 'date' : 'time', 'A dátumot és az időpontot együtt kell megadni.');
                }
                if ($booked > 0) {
                    throw ApiException::field('date', 'Az időpont nem módosítható, amíg vannak jelentkezők – mondd le az alkalmat, és hozz létre újat.');
                }
                $service = $this->services->find($businessId, (int) $session['service_id']) ?? throw ApiException::notFound();
                $staff = $this->staff->find($businessId, (int) $session['staff_id']) ?? throw ApiException::notFound();
                $startsAt = (new \DateTimeImmutable($request->date->format('Y-m-d')))->modify($request->time);
                if ($startsAt <= $this->clock->now()) {
                    throw ApiException::field('date', 'Az alkalom kezdete nem lehet múltbeli.');
                }
                $this->appointments->lockStaff((int) $staff['id']);
                $endsAt = $startsAt->modify('+' . (int) $service['duration_minutes'] . ' minutes');
                $this->ensureFree($staff, $startsAt, $endsAt, $id);
                $values['starts_at'] = $startsAt->format('Y-m-d H:i:s');
                $values['ends_at'] = $endsAt->format('Y-m-d H:i:s');
            }
            if ($values !== []) {
                $this->sessions->update($id, $values, $this->stamp());
            }
        });

        return $this->presentDetailed($this->find($businessId, $id));
    }

    /**
     * Az alkalom lemondása: minden aktív jelentkezés lemondódik (az ügyfelek e-mailt kapnak; az online fizetés
     * visszatérítése az 5. fázisban jön).
     *
     * @return array<string, mixed>
     */
    public function cancel(int $businessId, int $id): array
    {
        $this->authorize($businessId);
        $this->find($businessId, $id);

        $attendees = $this->db->transactional(function () use ($id): array {
            $session = $this->sessions->findForUpdate($id) ?? throw ApiException::notFound();
            $this->ensureScheduled($session);
            $this->sessions->update($id, ['status' => 'cancelled'], $this->stamp());

            return $this->sessions->activeAttendees($id);
        });
        foreach ($attendees as $attendee) {
            $this->booking->changeStatus($attendee, 'cancelled', true);
        }

        return $this->presentDetailed($this->find($businessId, $id));
    }

    /**
     * Jelentkező felvétele a vállalkozó által: rögtön megerősített foglalás, a férőhely-szabályok érvényesek.
     *
     * @return array<string, mixed>
     */
    public function addAttendee(int $businessId, int $id, GroupSessionAttendeeRequest $request): array
    {
        $this->authorize($businessId);
        $this->find($businessId, $id);

        $appointment = $this->db->transactional(function () use ($businessId, $id, $request): array {
            $session = $this->sessions->findForUpdate($id) ?? throw ApiException::notFound();
            $this->ensureScheduled($session);
            if (new \DateTimeImmutable($session['starts_at']) <= $this->clock->now()) {
                throw ApiException::field('customer_email', 'Erre az alkalomra már nem lehet jelentkezőt felvenni.');
            }
            $stamp = $this->stamp();
            $customer = $this->appointments->firstOrCreateCustomer((string) $request->customerEmail, (string) $request->customerName, $request->customerPhone, $stamp);
            if ($this->sessions->hasActiveAttendee($id, (int) $customer['id'])) {
                throw ApiException::field('customer_email', 'Ez az ügyfél már jelentkezett erre az alkalomra.');
            }
            if ($this->sessions->countActive($id) >= (int) $session['capacity']) {
                throw ApiException::field('customer_email', 'Ez az alkalom már betelt.');
            }
            $service = $this->services->find($businessId, (int) $session['service_id']);

            $appointmentId = $this->appointments->insert($businessId, [
                'staff_id' => $session['staff_id'], 'service_id' => $session['service_id'], 'customer_id' => $customer['id'],
                'starts_at' => $session['starts_at'], 'ends_at' => $session['ends_at'], 'status' => 'confirmed',
                'group_session_id' => $id, 'reschedulable' => 0, 'notes' => $request->notes,
                'total_price_huf' => max(0, self::effectivePrice($session, $service) ?? 0), 'addons_price_huf' => 0,
            ], $stamp);

            return $this->appointments->findById($appointmentId) ?? [];
        });

        if ($request->notifyCustomer ?? true) {
            $this->mails->sendConfirmation($appointment, false);
        }

        return $this->presentDetailed($this->find($businessId, $id));
    }

    /**
     * Az alkalom ára: a saját ára, ennek hiányában a szolgáltatásé.
     *
     * @param array<string, mixed>      $session
     * @param array<string, mixed>|null $service
     */
    public static function effectivePrice(array $session, ?array $service): ?int
    {
        if ($session['price_huf'] !== null) {
            return (int) $session['price_huf'];
        }

        return $service === null || $service['price_huf'] === null ? null : (int) $service['price_huf'];
    }

    // ─── Belső segédek ────────────────────────────────────────────

    private function authorize(int $businessId): void
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'group_sessions');
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        return $this->sessions->find($businessId, $id)
            ?? throw ApiException::notFound(sprintf('No query results for model [App\\Models\\GroupSession] %d', $id));
    }

    /** @param array<string, mixed> $session */
    private function ensureScheduled(array $session): void
    {
        if ($session['status'] === 'cancelled') {
            throw ApiException::field('group_session', 'Ez az alkalom már le van mondva.');
        }
    }

    /**
     * Az oktató szabad-e az időszakban: a vállalkozás nincs zárva, nincs szabadságon, nincs ütköző foglalása vagy másik
     * alkalma. (A heti munkaidőt nem kényszerítjük: az oktató a megszokott munkaidején kívül is tarthat órát.)
     *
     * @param array<string, mixed> $staff
     */
    private function ensureFree(array $staff, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, ?int $excludeSessionId): void
    {
        $day = $startsAt->setTime(0, 0);
        $when = $startsAt->format('Y.m.d. H:i');
        if ($this->availability->isBusinessClosed((int) $staff['business_id'], $day)) {
            throw ApiException::field('date', sprintf('A vállalkozás zárva tart ekkor: %s.', $when));
        }
        if ($this->availability->isStaffOnLeave((int) $staff['id'], $day)) {
            throw ApiException::field('staff_id', sprintf('Az oktató szabadságon van ekkor: %s.', $when));
        }

        $busy = $this->db->fetchOne(
            "SELECT 1 FROM appointments WHERE staff_id = ? AND status IN ('pending', 'confirmed') AND starts_at < ? AND ends_at > ?
               AND (group_session_id IS NULL OR ? IS NULL OR group_session_id <> ?) LIMIT 1",
            [$staff['id'], $endsAt->format('Y-m-d H:i:s'), $startsAt->format('Y-m-d H:i:s'), $excludeSessionId, $excludeSessionId],
        ) !== false;
        if ($busy || $this->sessions->existsOverlap((int) $staff['id'], $startsAt->format('Y-m-d H:i:s'), $endsAt->format('Y-m-d H:i:s'), $excludeSessionId)) {
            throw ApiException::field('time', sprintf('Az oktatónak már van foglalása vagy másik alkalma ekkor: %s.', $when));
        }
    }

    /**
     * @param array<string, mixed> $session
     *
     * @return array<string, mixed>
     */
    private function presentDetailed(array $session): array
    {
        $rows = [];
        foreach ($this->sessions->attendees((int) $session['id']) as $a) {
            $customer = $a['customer_id'] === null ? null : $this->appointments->customer((int) $a['customer_id']);
            $rows[] = [
                'appointment_id' => (int) $a['id'], 'status' => $a['status'], 'payment_status' => $a['payment_status'],
                'customer_id' => $a['customer_id'] === null ? null : (int) $a['customer_id'],
                'customer_name' => $customer['name'] ?? null, 'customer_email' => $customer['email'] ?? null, 'customer_phone' => $customer['phone'] ?? null,
                'notes' => $a['notes'],
            ];
        }
        $booked = count(array_filter($rows, static fn (array $r) => in_array($r['status'], ['pending', 'confirmed'], true)));

        return $this->present($session, $booked, $rows);
    }

    /**
     * @param array<string, mixed>             $session
     * @param list<array<string, mixed>>|null  $attendees
     *
     * @return array<string, mixed>
     */
    private function present(array $session, int $booked, ?array $attendees = null): array
    {
        $service = $this->services->find((int) $session['business_id'], (int) $session['service_id']);
        $staff = $this->staff->find((int) $session['business_id'], (int) $session['staff_id']);
        $capacity = (int) $session['capacity'];

        $data = [
            'id' => (int) $session['id'],
            'starts_at' => ApiDates::local(new \DateTimeImmutable($session['starts_at'])),
            'ends_at' => ApiDates::local(new \DateTimeImmutable($session['ends_at'])),
            'capacity' => $capacity,
            'booked' => $booked,
            'places_left' => max(0, $capacity - $booked),
            'price_huf' => self::effectivePrice($session, $service),
            'status' => $session['status'],
            'notes' => $session['notes'],
            'service' => $service === null ? null : ['id' => (int) $service['id'], 'name' => $service['name'], 'color' => $service['color'], 'duration_minutes' => (int) $service['duration_minutes']],
            'staff' => $staff === null ? null : ['id' => (int) $staff['id'], 'name' => $staff['name']],
        ];
        if ($attendees !== null) {
            $data['attendees'] = $attendees;
        }

        return $data;
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
