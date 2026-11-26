<?php

declare(strict_types=1);

namespace App\Staff;

use App\Booking\AppointmentMails;
use App\Booking\AppointmentStatusChanged;
use App\Business\BusinessAccess;
use App\Dto\Request\LeaveCreateRequest;
use App\Dto\Request\LeaveRejectRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Konkrét dátumú szabadságok / zárvatartások és a munkatársi igénylések elbírálása (a Laravel LeaveService). A heti
 * nyitvatartás mellett ez a másik válasz arra, mikor NEM lehet foglalni.
 *
 * Átmeneti (foglalás-fázis): az érintett foglalások lemondása közvetlen státuszváltás – a státusz-kezelők (várólista,
 * bérlet-visszaállítás…) és a lemondó e-mail a 3. fázisban kapcsolódnak be. A munkatársi portál igénylés-indítása a 6. fázisban jön.
 */
final class Leaves
{
    public function __construct(
        private readonly Connection $db,
        private readonly StaffRepository $staff,
        private readonly BusinessAccess $access,
        private readonly ClockInterface $clock,
        private readonly AppointmentMails $mails,
        private readonly EventDispatcherInterface $events,
    ) {
    }

    // ─── Tulajdonosi műveletek ───────────────────────────────

    /** Az aktuális és jövőbeli, illetve az elmúlt 30 nap szabadságai. @return list<array<string, mixed>> */
    public function list(int $businessId): array
    {
        $this->access->owned($businessId);
        $since = $this->clock->now()->modify('-30 days')->format('Y-m-d');

        return array_map(
            fn (array $leave) => $this->leaveItem($leave),
            $this->db->fetchAllAssociative('SELECT * FROM leaves WHERE business_id = ? AND date_to >= ? ORDER BY date_from ASC', [$businessId, $since]),
        );
    }

    /** @return array{leave: array<string, mixed>, affected_appointments: int, cancelled_appointments: int} */
    public function create(int $businessId, LeaveCreateRequest $request): array
    {
        $this->access->owned($businessId);

        // null = az egész vállalkozás zárva
        if ($request->staffId !== null && !$this->staff->existsInBusiness($request->staffId, $businessId)) {
            throw ApiException::field('staff_id', 'A kiválasztott munkatárs érvénytelen.');
        }
        $from = $request->dateFrom?->format('Y-m-d') ?? '';
        $to = $request->dateTo?->format('Y-m-d') ?? '';
        if ($from < $this->clock->now()->format('Y-m-d')) {
            throw ApiException::field('date_from', 'A kezdő dátum nem lehet múltbeli.');
        }
        if ($to < $from) {
            throw ApiException::field('date_to', 'A záró dátum nem lehet korábbi a kezdő dátumnál.');
        }

        $stamp = $this->stamp();
        $this->db->insert('leaves', [
            'uuid' => Uuid::v4()->toRfc4122(), 'business_id' => $businessId, 'staff_id' => $request->staffId,
            'date_from' => $from, 'date_to' => $to, 'reason' => $request->reason, 'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
        $leave = $this->findLeave($businessId, (int) $this->db->lastInsertId());

        $affected = $this->affectedAppointmentIds($leave);
        $cancelled = 0;
        if ($request->cancelAffected === true && $affected !== []) {
            $oldStatuses = $this->db->fetchAllKeyValue('SELECT id, status FROM appointments WHERE id IN (?)', [$affected], [\Doctrine\DBAL\ArrayParameterType::INTEGER]);
            $cancelled = $this->db->executeStatement(
                "UPDATE appointments SET status = 'cancelled', updated_at = ? WHERE id IN (?)",
                [$stamp, $affected],
                [\Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ArrayParameterType::INTEGER],
            );
            // Az ügyfelek értesítést kapnak, és a státusz-kezelők (várólista…) is értesülnek.
            foreach ($affected as $appointmentId) {
                $this->events->dispatch(new AppointmentStatusChanged($appointmentId, (string) ($oldStatuses[$appointmentId] ?? 'confirmed'), 'cancelled'));
                $row = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ?', [$appointmentId]);
                if ($row !== false) {
                    $this->mails->sendCancelled($row);
                }
            }
        }

        return [
            'leave' => $this->leaveItem($leave, count($affected) - $cancelled),
            'affected_appointments' => count($affected),
            'cancelled_appointments' => $cancelled,
        ];
    }

    public function delete(int $businessId, int $id): void
    {
        $this->access->owned($businessId);
        $this->findLeave($businessId, $id);
        $this->db->delete('leaves', ['id' => $id]);
    }

    /**
     * status: pending (alapértelmezett) | approved | rejected | cancelled | all
     *
     * @return list<array<string, mixed>>
     */
    public function requests(int $businessId, ?string $status): array
    {
        $this->access->owned($businessId);
        $wanted = $status ?? 'pending';
        $rows = $wanted === 'all'
            ? $this->db->fetchAllAssociative('SELECT * FROM leave_requests WHERE business_id = ? ORDER BY date_from ASC', [$businessId])
            : $this->db->fetchAllAssociative('SELECT * FROM leave_requests WHERE business_id = ? AND status = ? ORDER BY date_from ASC', [$businessId, $wanted]);

        return array_map($this->requestItem(...), $rows);
    }

    /**
     * Jóváhagyáskor jön létre a valódi szabadság – onnantól ugyanúgy blokkolja a foglalhatóságot. Az érintett
     * foglalásokat NEM mondjuk le automatikusan.
     *
     * @return array{request: array<string, mixed>, leave: array<string, mixed>}
     */
    public function approve(int $businessId, int $id): array
    {
        $this->access->owned($businessId);
        $request = $this->findRequest($businessId, $id);
        $this->ensurePending($request);

        $stamp = $this->stamp();
        $this->db->insert('leaves', [
            'uuid' => Uuid::v4()->toRfc4122(), 'business_id' => $businessId, 'staff_id' => $request['staff_id'],
            'date_from' => $request['date_from'], 'date_to' => $request['date_to'],
            'reason' => ($request['reason'] ?? '') === '' ? 'Szabadság' : $request['reason'],
            'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
        $leaveId = (int) $this->db->lastInsertId();
        $this->db->update('leave_requests', ['status' => 'approved', 'decided_at' => $stamp, 'leave_id' => $leaveId, 'updated_at' => $stamp], ['id' => $id]);

        return ['request' => $this->requestItem($this->findRequest($businessId, $id)), 'leave' => $this->leaveItem($this->findLeave($businessId, $leaveId))];
    }

    /** @return array<string, mixed> */
    public function reject(int $businessId, int $id, ?LeaveRejectRequest $body): array
    {
        $this->access->owned($businessId);
        $request = $this->findRequest($businessId, $id);
        $this->ensurePending($request);

        $stamp = $this->stamp();
        $this->db->update('leave_requests', ['status' => 'rejected', 'decided_at' => $stamp, 'response_note' => $body?->responseNote, 'updated_at' => $stamp], ['id' => $id]);

        return $this->requestItem($this->findRequest($businessId, $id));
    }

    // ─── Munkatársi műveletek (portál) ───────────────────────

    /** A munkatárs saját igénylései (legutóbbi 50, kezdő nap szerint csökkenően). @return list<array<string, mixed>> */
    public function requestsOfStaff(int $staffId): array
    {
        return array_map(
            $this->requestItem(...),
            $this->db->fetchAllAssociative('SELECT * FROM leave_requests WHERE staff_id = ? ORDER BY date_from DESC LIMIT 50', [$staffId]),
        );
    }

    /** @param array<string, mixed> $staff @return array<string, mixed> */
    public function requestAsStaff(array $staff, string $from, string $to, ?string $reason): array
    {
        if ($from < $this->clock->now()->format('Y-m-d')) {
            throw ApiException::field('date_from', 'A kezdő dátum nem lehet múltbeli.');
        }
        if ($to < $from) {
            throw ApiException::field('date_to', 'A záró dátum nem lehet korábbi a kezdő dátumnál.');
        }
        $stamp = $this->stamp();
        $this->db->insert('leave_requests', [
            'business_id' => $staff['business_id'], 'staff_id' => $staff['id'], 'date_from' => $from, 'date_to' => $to,
            'reason' => $reason === '' ? null : $reason, 'status' => 'pending', 'created_at' => $stamp, 'updated_at' => $stamp,
        ]);

        return $this->requestItem($this->findRequest((int) $staff['business_id'], (int) $this->db->lastInsertId()));
    }

    /** Csak a saját, még függő igénylés vonható vissza. @param array<string, mixed> $staff @return array<string, mixed> */
    public function cancelRequestOf(array $staff, int $id): array
    {
        $request = $this->db->fetchAssociative('SELECT * FROM leave_requests WHERE id = ?', [$id]);
        if ($request === false || (int) $request['staff_id'] !== (int) $staff['id']) {
            throw new ApiException(404, '');
        }
        $this->ensurePending($request);
        $this->db->update('leave_requests', ['status' => 'cancelled', 'updated_at' => $this->stamp()], ['id' => $id]);

        return $this->requestItem($this->findRequest((int) $staff['business_id'], $id));
    }

    // ─── Közös ───────────────────────────────────────────────

    /**
     * Leave::affectedAppointmentsQuery – élő, jövőbeli foglalások az időszakban.
     *
     * @param array<string, mixed> $leave
     *
     * @return list<int>
     */
    private function affectedAppointmentIds(array $leave): array
    {
        $params = [$leave['business_id'], $this->clock->now()->format('Y-m-d H:i:s'), $leave['date_from'] . ' 00:00:00', (new \DateTimeImmutable($leave['date_to']))->modify('+1 day')->format('Y-m-d') . ' 00:00:00'];
        $sql = "SELECT id FROM appointments WHERE business_id = ? AND status IN ('pending', 'confirmed') AND starts_at >= ? AND starts_at >= ? AND starts_at < ?";
        if ($leave['staff_id'] !== null) {
            $sql .= ' AND staff_id = ?';
            $params[] = $leave['staff_id'];
        }

        return array_map('intval', $this->db->fetchFirstColumn($sql, $params));
    }

    /**
     * A Laravel LeaveResource. staff = null → az egész vállalkozás zárva.
     *
     * @param array<string, mixed> $leave
     *
     * @return array<string, mixed>
     */
    private function leaveItem(array $leave, ?int $affected = null): array
    {
        return [
            'id' => (int) $leave['id'],
            'staff' => $this->staffRef($leave['staff_id']),
            'date_from' => $leave['date_from'],
            'date_to' => $leave['date_to'],
            'reason' => $leave['reason'],
            'affected_appointments_count' => $affected ?? count($this->affectedAppointmentIds($leave)),
        ];
    }

    /**
     * A Laravel LeaveRequestResource.
     *
     * @param array<string, mixed> $request
     *
     * @return array<string, mixed>
     */
    private function requestItem(array $request): array
    {
        return [
            'id' => (int) $request['id'],
            'staff' => $this->staffRef($request['staff_id']),
            'date_from' => $request['date_from'],
            'date_to' => $request['date_to'],
            'reason' => $request['reason'],
            'status' => $request['status'],
            'response_note' => $request['response_note'],
            'decided_at' => ApiDates::utc($request['decided_at'] === null ? null : new \DateTimeImmutable($request['decided_at'])),
            'created_at' => ApiDates::utc($request['created_at'] === null ? null : new \DateTimeImmutable($request['created_at'])),
        ];
    }

    /** @return array{id: int, name: string}|null */
    private function staffRef(mixed $staffId): ?array
    {
        if ($staffId === null) {
            return null;
        }
        $name = $this->db->fetchOne('SELECT name FROM staff WHERE id = ?', [$staffId]);

        return $name === false ? null : ['id' => (int) $staffId, 'name' => (string) $name];
    }

    /** @return array<string, mixed> */
    private function findLeave(int $businessId, int $id): array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM leaves WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row !== false ? $row : throw ApiException::notFound(sprintf('No query results for model [App\\Models\\Leave] %d', $id));
    }

    /** @return array<string, mixed> */
    private function findRequest(int $businessId, int $id): array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM leave_requests WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row !== false ? $row : throw ApiException::notFound(sprintf('No query results for model [App\\Models\\LeaveRequest] %d', $id));
    }

    /** @param array<string, mixed> $request */
    private function ensurePending(array $request): void
    {
        if ($request['status'] !== 'pending') {
            throw ApiException::field('leave_request', 'Ezt az igénylést már elbírálták vagy visszavonták.');
        }
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
