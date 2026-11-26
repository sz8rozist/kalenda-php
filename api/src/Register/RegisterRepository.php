<?php

declare(strict_types=1);

namespace App\Register;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/** A `payments` és `register_closures` tábla, valamint a pénztári összesítők lekérdezései (SQL csak itt). */
final class RegisterRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    // ─── Tételek ───────────────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function findPayment(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM payments WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $values */
    public function insertPayment(array $values, string $stamp): int
    {
        $this->db->insert('payments', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    public function deletePayment(int $id): void
    {
        $this->db->delete('payments', ['id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function day(int $businessId, string $from, string $to): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM payments WHERE business_id = ? AND paid_at >= ? AND paid_at < ? ORDER BY paid_at, id', [$businessId, $from, $to]);
    }

    public function incomeForAppointment(int $appointmentId): int
    {
        return (int) $this->db->fetchOne("SELECT COALESCE(SUM(amount_huf), 0) FROM payments WHERE appointment_id = ? AND kind = 'income'", [$appointmentId]);
    }

    /**
     * @param list<int> $appointmentIds
     *
     * @return array<int, int>
     */
    public function incomeByAppointment(array $appointmentIds): array
    {
        if ($appointmentIds === []) {
            return [];
        }
        $rows = $this->db->fetchAllAssociative(
            "SELECT appointment_id, SUM(amount_huf) AS total FROM payments WHERE kind = 'income' AND appointment_id IN (?) GROUP BY appointment_id",
            [$appointmentIds],
            [ArrayParameterType::INTEGER],
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['appointment_id']] = (int) $r['total'];
        }

        return $map;
    }

    // ─── Foglalások (a pénztár nézőpontjából) ──────────────────────────────────

    /** @return array<string, mixed>|null */
    public function findAppointment(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** Az online előleg a napon (a fizetés időpontja szerint) – csak tájékoztatás. */
    public function onlinePaid(int $businessId, string $from, string $to): int
    {
        return (int) $this->db->fetchOne(
            "SELECT COALESCE(SUM(payment_amount_huf), 0) FROM appointments WHERE business_id = ? AND payment_status = 'paid' AND paid_at >= ? AND paid_at < ?",
            [$businessId, $from, $to],
        );
    }

    /**
     * A napon esedékes, lefizethető foglalások (megerősített / teljesített, a napra eső kezdéssel).
     *
     * @return list<array<string, mixed>>
     */
    public function payableAppointments(int $businessId, string $from, string $to): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT a.*, c.name AS customer_name, s.name AS service_name, st.name AS staff_name
             FROM appointments a
             LEFT JOIN customers c ON c.id = a.customer_id
             LEFT JOIN services s ON s.id = a.service_id
             LEFT JOIN staff st ON st.id = a.staff_id
             WHERE a.business_id = ? AND a.status IN ('confirmed', 'completed') AND a.total_price_huf > 0 AND a.starts_at >= ? AND a.starts_at < ?
             ORDER BY a.starts_at",
            [$businessId, $from, $to],
        );
    }

    public function serviceName(int $serviceId): ?string
    {
        $name = $this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$serviceId]);

        return $name === false ? null : (string) $name;
    }

    /** @return array{id: int, name: string}|null */
    public function customerRef(int $customerId): ?array
    {
        $row = $this->db->fetchAssociative('SELECT id, name FROM customers WHERE id = ?', [$customerId]);

        return $row === false ? null : ['id' => (int) $row['id'], 'name' => (string) $row['name']];
    }

    /** @return array{id: int, name: string}|null */
    public function staffRef(int $staffId): ?array
    {
        $row = $this->db->fetchAssociative('SELECT id, name FROM staff WHERE id = ?', [$staffId]);

        return $row === false ? null : ['id' => (int) $row['id'], 'name' => (string) $row['name']];
    }

    // ─── Zárások ───────────────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function closureFor(int $businessId, string $date): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM register_closures WHERE business_id = ? AND date = ?', [$businessId, $date]);

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public function recentClosures(int $businessId, int $limit): array
    {
        return $this->db->fetchAllAssociative("SELECT * FROM register_closures WHERE business_id = ? ORDER BY date DESC LIMIT {$limit}", [$businessId]);
    }

    /** Az utolsó korábbi zárás leszámolt készpénze (ennyi maradt a kasszában). */
    public function previousCountedCash(int $businessId, string $date): int
    {
        return (int) $this->db->fetchOne('SELECT counted_cash_huf FROM register_closures WHERE business_id = ? AND date < ? ORDER BY date DESC LIMIT 1', [$businessId, $date]);
    }

    /** @param array<string, mixed> $values */
    public function insertClosure(array $values, string $stamp): int
    {
        $this->db->insert('register_closures', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    public function reopen(int $businessId, string $date): void
    {
        $this->db->delete('register_closures', ['business_id' => $businessId, 'date' => $date]);
    }

    /** @return array<string, mixed> */
    public function businessSettings(int $businessId): array
    {
        return $this->db->fetchAssociative('SELECT * FROM businesses WHERE id = ?', [$businessId]) ?: [];
    }
}
