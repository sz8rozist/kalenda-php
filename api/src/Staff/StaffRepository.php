<?php

declare(strict_types=1);

namespace App\Staff;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Uid\Uuid;

/** A `staff`, `staff_hours`, `staff_services` táblák (SQL csak itt). */
final class StaffRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function forBusiness(int $businessId): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM staff WHERE business_id = ? ORDER BY id ASC', [$businessId]);
    }

    /** @return array<string, mixed>|null */
    public function find(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM staff WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    public function existsInBusiness(int $id, int $businessId): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM staff WHERE id = ? AND business_id = ?', [$id, $businessId]) !== false;
    }

    /** A vállalkozás első (a szóló módban a tulajdonos) munkatársa. */
    public function firstId(int $businessId): ?int
    {
        $id = $this->db->fetchOne('SELECT id FROM staff WHERE business_id = ? ORDER BY id LIMIT 1', [$businessId]);

        return $id === false ? null : (int) $id;
    }

    public function countByKind(int $businessId, string $kind): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM staff WHERE business_id = ? AND kind = ?', [$businessId, $kind]);
    }

    /** @param array<string, mixed> $values */
    public function insert(int $businessId, array $values, string $stamp): int
    {
        $this->db->insert('staff', $values + [
            'uuid' => Uuid::v4()->toRfc4122(),
            'business_id' => $businessId,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function update(int $id, array $values, string $stamp): void
    {
        $this->db->update('staff', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    /** @param list<int> $staffIds @return array<int, list<int>> munkatárs → szolgáltatás-azonosítók (rendezve) */
    public function serviceIds(array $staffIds): array
    {
        if ($staffIds === []) {
            return [];
        }
        $map = [];
        foreach ($this->db->fetchAllAssociative('SELECT staff_id, service_id FROM staff_services WHERE staff_id IN (?) ORDER BY service_id', [$staffIds], [ArrayParameterType::INTEGER]) as $row) {
            $map[(int) $row['staff_id']][] = (int) $row['service_id'];
        }

        return $map;
    }

    /**
     * Összes és jövőbeli, élő foglalások munkatársanként – ez utóbbi ügyfelei értesítést kapnak, ha a munkatársat törlik.
     *
     * @return array<int, array{total: int, upcoming: int}>
     */
    public function appointmentCounts(int $businessId, string $now): array
    {
        $map = [];
        foreach ($this->db->fetchAllAssociative(
            "SELECT staff_id, COUNT(*) AS total, SUM(starts_at >= ? AND status IN ('pending', 'confirmed')) AS upcoming FROM appointments WHERE business_id = ? GROUP BY staff_id",
            [$now, $businessId],
        ) as $row) {
            $map[(int) $row['staff_id']] = ['total' => (int) $row['total'], 'upcoming' => (int) $row['upcoming']];
        }

        return $map;
    }

    /** @return list<array<string, mixed>> */
    public function hours(int $staffId): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM staff_hours WHERE staff_id = ? ORDER BY day_of_week ASC', [$staffId]);
    }

    public function hasHours(int $staffId): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM staff_hours WHERE staff_id = ? LIMIT 1', [$staffId]) !== false;
    }

    public function saveHour(int $staffId, int $day, string $start, string $end, bool $dayOff, string $stamp): void
    {
        $updated = $this->db->executeStatement(
            'UPDATE staff_hours SET start_at = ?, end_at = ?, is_day_off = ?, updated_at = ? WHERE staff_id = ? AND day_of_week = ?',
            [$start, $end, (int) $dayOff, $stamp, $staffId, $day],
        );
        if ($updated === 0 && !$this->hourExists($staffId, $day)) {
            $this->db->insert('staff_hours', [
                'uuid' => Uuid::v4()->toRfc4122(), 'staff_id' => $staffId, 'day_of_week' => $day,
                'start_at' => $start, 'end_at' => $end, 'is_day_off' => (int) $dayOff, 'created_at' => $stamp, 'updated_at' => $stamp,
            ]);
        }
    }

    private function hourExists(int $staffId, int $day): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM staff_hours WHERE staff_id = ? AND day_of_week = ?', [$staffId, $day]) !== false;
    }

    /** @return list<int> */
    public function currentServiceIds(int $staffId): array
    {
        return array_map('intval', $this->db->fetchFirstColumn('SELECT service_id FROM staff_services WHERE staff_id = ? ORDER BY service_id', [$staffId]));
    }

    /** sync(): pontosan a megadott szolgáltatások maradnak. @param list<int> $serviceIds */
    public function syncServices(int $staffId, array $serviceIds, string $stamp): void
    {
        $wanted = array_values(array_unique($serviceIds));
        $current = $this->currentServiceIds($staffId);

        $remove = array_values(array_diff($current, $wanted));
        if ($remove !== []) {
            $this->db->executeStatement('DELETE FROM staff_services WHERE staff_id = ? AND service_id IN (?)', [$staffId, $remove], [ParameterType::INTEGER, ArrayParameterType::INTEGER]);
        }
        foreach (array_diff($wanted, $current) as $position => $serviceId) {
            $this->db->insert('staff_services', ['staff_id' => $staffId, 'service_id' => $serviceId, 'position' => $position, 'created_at' => $stamp, 'updated_at' => $stamp]);
        }
    }

    /** Munkatárs törlése MINDEN hozzá kapcsolódó rekorddal (a foglalások gyerek-rekordjai DB-szinten cascade-elnek). Az érintett foglalások száma. */
    public function deleteCascade(int $staffId): int
    {
        $appointments = (int) $this->db->fetchOne('SELECT COUNT(*) FROM appointments WHERE staff_id = ?', [$staffId]);
        foreach (['appointments', 'staff_hours', 'staff_breaks', 'staff_services', 'waitlist', 'group_sessions'] as $table) {
            $this->db->delete($table, ['staff_id' => $staffId]);
        }
        $this->db->delete('staff', ['id' => $staffId]);

        return $appointments;
    }

    /** @return list<array<string, mixed>> az élő, jövőbeli foglalások (a törlés előtti értesítéshez) */
    public function upcomingLiveAppointments(int $staffId, string $now): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT * FROM appointments WHERE staff_id = ? AND starts_at >= ? AND status IN ('pending', 'confirmed')",
            [$staffId, $now],
        );
    }
}
