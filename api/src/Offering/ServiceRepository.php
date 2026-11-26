<?php

declare(strict_types=1);

namespace App\Offering;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/** A `services` tábla (SQL csak itt). */
final class ServiceRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function forBusiness(int $businessId): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM services WHERE business_id = ? ORDER BY name ASC', [$businessId]);
    }

    /** @return array<string, mixed>|null */
    public function find(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM services WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $values */
    public function insert(int $businessId, array $values, string $stamp): int
    {
        $this->db->insert('services', $values + [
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
        $this->db->update('services', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->delete('services', ['id' => $id]);
    }

    public function countForBusiness(int $businessId): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM services WHERE business_id = ?', [$businessId]);
    }

    /** Foglalásszám szolgáltatásonként. @return array<int, int> */
    public function appointmentCounts(int $businessId): array
    {
        $counts = [];
        foreach ($this->db->fetchAllAssociative('SELECT service_id, COUNT(*) AS total FROM appointments WHERE business_id = ? GROUP BY service_id', [$businessId]) as $row) {
            $counts[(int) $row['service_id']] = (int) $row['total'];
        }

        return $counts;
    }

    public function appointmentCount(int $id): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM appointments WHERE service_id = ?', [$id]);
    }

    /** Foglalással vagy csoportos alkalommal rendelkezik-e (akkor nem törölhető, csak inaktiválható). */
    public function isReferenced(int $id): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM appointments WHERE service_id = ? LIMIT 1', [$id]) !== false
            || $this->db->fetchOne('SELECT 1 FROM group_sessions WHERE service_id = ? LIMIT 1', [$id]) !== false;
    }

    public function existsInBusiness(int $id, int $businessId): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM services WHERE id = ? AND business_id = ?', [$id, $businessId]) !== false;
    }

    /** A vállalkozás szolgáltatásai a megadott azonosítók közül. @param list<int> $ids @return list<int> */
    public function idsInBusiness(array $ids, int $businessId): array
    {
        if ($ids === []) {
            return [];
        }

        return array_map('intval', $this->db->fetchFirstColumn(
            'SELECT id FROM services WHERE business_id = ? AND id IN (?)',
            [$businessId, $ids],
            [\Doctrine\DBAL\ParameterType::INTEGER, ArrayParameterType::INTEGER],
        ));
    }
}
