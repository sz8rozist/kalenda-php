<?php

declare(strict_types=1);

namespace App\Timesheet;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/** A `time_entries` és `timesheet_closures` tábla, valamint a bér-számítás forrásadatai (SQL csak itt). */
final class TimesheetRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    // ─── Beosztás a munkatársról ───────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function findStaff(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM staff WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public function persons(int $businessId): array
    {
        return $this->db->fetchAllAssociative("SELECT * FROM staff WHERE business_id = ? AND kind = 'person' ORDER BY name", [$businessId]);
    }

    /** @param array<string, mixed> $values */
    public function updateStaff(int $id, array $values, string $stamp): void
    {
        $this->db->update('staff', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function activePaidStaff(int $businessId): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM staff WHERE business_id = ? AND is_active = 1 AND pay_type IS NOT NULL', [$businessId]);
    }

    /**
     * @param list<int> $staffIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    public function hoursOf(array $staffIds): array
    {
        return $this->grouped('SELECT * FROM staff_hours WHERE staff_id IN (?) ORDER BY id', $staffIds);
    }

    /**
     * @param list<int> $staffIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    public function breaksOf(array $staffIds): array
    {
        return $this->grouped('SELECT * FROM staff_breaks WHERE staff_id IN (?) ORDER BY id', $staffIds);
    }

    /** @return list<int> */
    public function closedWeekdays(int $businessId): array
    {
        return array_map('intval', $this->db->fetchFirstColumn('SELECT day_of_week FROM business_hours WHERE business_id = ? AND is_closed = 1', [$businessId]));
    }

    /** @return list<array<string, mixed>> */
    public function leavesOverlapping(int $businessId, string $start, string $end): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM leaves WHERE business_id = ? AND date_from <= ? AND date_to >= ?', [$businessId, $end, $start]);
    }

    /**
     * Megtartott (lezárult) foglalások munkatársanként.
     *
     * @return array<int, list<array{starts_at: string, ends_at: string, price: int}>>
     */
    public function workedAppointments(int $businessId, string $from, string $to, string $now): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT staff_id, starts_at, ends_at, COALESCE(total_price_huf, 0) AS price FROM appointments
             WHERE business_id = ? AND status IN ('completed', 'confirmed') AND starts_at >= ? AND starts_at < ? AND ends_at <= ?",
            [$businessId, $from, $to, $now],
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['staff_id']][] = ['starts_at' => $r['starts_at'], 'ends_at' => $r['ends_at'], 'price' => (int) $r['price']];
        }

        return $map;
    }

    /** @return array<int, int> */
    public function productRevenueByStaff(int $businessId, string $from, string $to): array
    {
        $map = [];
        foreach ($this->db->fetchAllAssociative('SELECT staff_id, SUM(total_huf) AS revenue FROM product_sales WHERE business_id = ? AND sold_at >= ? AND sold_at < ? AND staff_id IS NOT NULL GROUP BY staff_id', [$businessId, $from, $to]) as $r) {
            $map[(int) $r['staff_id']] = (int) $r['revenue'];
        }

        return $map;
    }

    // ─── Műszakok ──────────────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function findEntry(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM time_entries WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function openEntry(int $staffId): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM time_entries WHERE staff_id = ? AND clock_out_at IS NULL ORDER BY clock_in_at DESC LIMIT 1', [$staffId]);

        return $row === false ? null : $row;
    }

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public function searchEntries(int $businessId, ?int $staffId, string $from, string $to, int $limit, int $offset): array
    {
        $where = 'business_id = ? AND clock_in_at >= ? AND clock_in_at < ?' . ($staffId !== null ? ' AND staff_id = ?' : '');
        $params = $staffId !== null ? [$businessId, $from, $to, $staffId] : [$businessId, $from, $to];

        return [
            'rows' => $this->db->fetchAllAssociative("SELECT * FROM time_entries WHERE {$where} ORDER BY clock_in_at DESC, id DESC LIMIT {$limit} OFFSET {$offset}", $params),
            'total' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM time_entries WHERE {$where}", $params),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function entriesOfStaff(int $staffId, string $from, string $to): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM time_entries WHERE staff_id = ? AND clock_in_at >= ? AND clock_in_at < ? ORDER BY clock_in_at DESC, id DESC', [$staffId, $from, $to]);
    }

    /** @return array<int, list<array<string, mixed>>> */
    public function entriesInRange(int $businessId, string $from, string $to): array
    {
        $map = [];
        foreach ($this->db->fetchAllAssociative('SELECT * FROM time_entries WHERE business_id = ? AND clock_in_at >= ? AND clock_in_at < ?', [$businessId, $from, $to]) as $r) {
            $map[(int) $r['staff_id']][] = $r;
        }

        return $map;
    }

    public function hasOpenEntry(int $businessId, string $from, string $to): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM time_entries WHERE business_id = ? AND clock_out_at IS NULL AND clock_in_at >= ? AND clock_in_at < ? LIMIT 1', [$businessId, $from, $to]);
    }

    public function overlaps(int $staffId, ?int $exceptId, string $clockIn, string $clockOut): bool
    {
        return (bool) $this->db->fetchOne(
            'SELECT 1 FROM time_entries WHERE staff_id = ? AND (? IS NULL OR id <> ?) AND clock_in_at < ? AND (clock_out_at IS NULL OR clock_out_at > ?) LIMIT 1',
            [$staffId, $exceptId, $exceptId, $clockOut, $clockIn],
        );
    }

    /** @param array<string, mixed> $values */
    public function insertEntry(array $values, string $stamp): int
    {
        $this->db->insert('time_entries', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function updateEntry(int $id, array $values, string $stamp): void
    {
        $this->db->update('time_entries', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    public function deleteEntry(int $id): void
    {
        $this->db->delete('time_entries', ['id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function breaksFor(int $staffId): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM staff_breaks WHERE staff_id = ? ORDER BY day_of_week, start_at', [$staffId]);
    }

    // ─── Havi zárás és bér-kiadás ──────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function closure(int $businessId, string $month): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM timesheet_closures WHERE business_id = ? AND month = ?', [$businessId, $month]);

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $values */
    public function insertClosure(array $values, string $stamp): int
    {
        $this->db->insert('timesheet_closures', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    public function deleteClosure(int $businessId, string $month): void
    {
        $this->db->delete('timesheet_closures', ['business_id' => $businessId, 'month' => $month]);
    }

    /** A 14 órája nyitva maradt műszakok, amelyekről még nem ment értesítő. @return list<array<string, mixed>> */
    public function staleUnnotified(string $threshold): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM time_entries WHERE clock_out_at IS NULL AND clock_in_at < ? AND stale_notified_at IS NULL', [$threshold]);
    }

    public function lockBusiness(int $businessId): void
    {
        $this->db->fetchOne('SELECT id FROM businesses WHERE id = ? FOR UPDATE', [$businessId]);
    }

    public function payrollExpenseExists(int $businessId, string $vendor, string $date): bool
    {
        return (bool) $this->db->fetchOne("SELECT 1 FROM expenses WHERE business_id = ? AND category = 'bér' AND vendor = ? AND expense_date = ? LIMIT 1", [$businessId, $vendor, $date]);
    }

    public function insertPayrollExpense(int $businessId, int $amount, string $date, string $vendor, string $stamp): void
    {
        $this->db->insert('expenses', [
            'business_id' => $businessId, 'category' => 'bér', 'amount_huf' => $amount, 'expense_date' => $date, 'vendor' => $vendor,
            'is_recurring' => 0, 'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function grouped(string $sql, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $map = [];
        foreach ($this->db->fetchAllAssociative($sql, [$ids], [ArrayParameterType::INTEGER]) as $r) {
            $map[(int) $r['staff_id']][] = $r;
        }

        return $map;
    }
}
