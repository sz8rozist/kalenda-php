<?php

declare(strict_types=1);

namespace App\Passes;

use Doctrine\DBAL\Connection;

/** A `pass_types` és `customer_passes` tábla (SQL csak itt). */
final class PassRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    // ─── Konstrukciók ──────────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function findType(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM pass_types WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function typeById(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM pass_types WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public function types(int $businessId, bool $onlyActive = false): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT * FROM pass_types WHERE business_id = ?' . ($onlyActive ? ' AND is_active = 1' : '') . ' ORDER BY ' . ($onlyActive ? 'kind ASC, price_huf ASC' : 'is_active DESC, name ASC'),
            [$businessId],
        );
    }

    /** @param array<string, mixed> $values */
    public function insertType(array $values, string $stamp): int
    {
        $this->db->insert('pass_types', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    public function setTypeActive(int $id, bool $active, string $stamp): void
    {
        $this->db->update('pass_types', ['is_active' => (int) $active, 'updated_at' => $stamp], ['id' => $id]);
    }

    public function deleteType(int $id): void
    {
        $this->db->delete('pass_types', ['id' => $id]);
    }

    public function paidCount(int $typeId): int
    {
        return (int) $this->db->fetchOne("SELECT COUNT(*) FROM customer_passes WHERE pass_type_id = ? AND payment_status = 'paid'", [$typeId]);
    }

    // ─── Eladott példányok ─────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM customer_passes WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function findByUuid(string $uuid): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM customer_passes WHERE uuid = ?', [$uuid]);

        return $row === false ? null : $row;
    }

    /** Sorzárral (tranzakcióban): két párhuzamos beváltás ne költse el kétszer ugyanazt a keretet. @return array<string, mixed>|null */
    public function findByCodeForUpdate(int $businessId, string $code): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM customer_passes WHERE business_id = ? AND code = ? FOR UPDATE', [$businessId, $code]);

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function findByCode(int $businessId, string $code): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM customer_passes WHERE business_id = ? AND code = ?', [$businessId, $code]);

        return $row === false ? null : $row;
    }

    public function codeExists(string $code): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM customer_passes WHERE code = ?', [$code]);
    }

    /** @param array<string, mixed> $values */
    public function insertPass(array $values, string $stamp): int
    {
        $this->db->insert('customer_passes', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function updatePass(int $id, array $values, string $stamp): void
    {
        $this->db->update('customer_passes', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    /** Eladott (kifizetett) példányok, legújabb elöl. @return array{rows: list<array<string, mixed>>, total: int} */
    public function sold(int $businessId, int $limit, int $offset): array
    {
        return [
            'rows' => $this->db->fetchAllAssociative(
                "SELECT * FROM customer_passes WHERE business_id = ? AND payment_status = 'paid' ORDER BY created_at DESC, id DESC LIMIT {$limit} OFFSET {$offset}",
                [$businessId],
            ),
            'total' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM customer_passes WHERE business_id = ? AND payment_status = 'paid'", [$businessId]),
        ];
    }

    public function serviceExists(int $businessId, int $serviceId): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM services WHERE id = ? AND business_id = ?', [$serviceId, $businessId]);
    }

    /** @return array<string, mixed>|null */
    public function serviceRow(int $serviceId): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM services WHERE id = ?', [$serviceId]);

        return $row === false ? null : $row;
    }

    public function serviceName(int $serviceId): ?string
    {
        $name = $this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$serviceId]);

        return $name === false ? null : (string) $name;
    }
}
