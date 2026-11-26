<?php

declare(strict_types=1);

namespace App\Customers;

use Doctrine\DBAL\Connection;

/** Az ügyféltörzs lekérdezései: `customers`, `business_customers`, foglalás-statisztika, hűségpont-napló (SQL csak itt). */
final class CustomerRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * A vállalkozás ügyfelei foglalás-statisztikával, utolsó látogatás szerint csökkenően.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function search(int $businessId, string $now, ?string $term, int $limit, int $offset): array
    {
        $like = $term === null ? null : '%' . addcslashes($term, '%_\\') . '%';
        $where = '(? IS NULL OR c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)';
        $params = [$businessId, $like, $like, $like, $like];

        $rows = $this->db->fetchAllAssociative(
            "SELECT c.id, c.name, c.email, c.phone,
                    COUNT(*) AS total_count,
                    SUM(a.status = 'completed') AS completed_count,
                    SUM(a.status = 'no_show') AS no_show_count,
                    SUM(a.status = 'cancelled') AS cancelled_count,
                    SUM(a.status IN ('pending', 'confirmed') AND a.starts_at >= ?) AS upcoming_count,
                    SUM(CASE WHEN a.status = 'completed' THEN COALESCE(a.total_price_huf, 0) ELSE 0 END) AS total_spent,
                    MAX(CASE WHEN a.status = 'completed' THEN a.starts_at END) AS last_visit_at
             FROM customers c JOIN appointments a ON a.customer_id = c.id AND a.business_id = ?
             WHERE {$where}
             GROUP BY c.id, c.name, c.email, c.phone
             ORDER BY MAX(CASE WHEN a.status = 'completed' THEN a.starts_at END) IS NULL, MAX(CASE WHEN a.status = 'completed' THEN a.starts_at END) DESC, c.name
             LIMIT {$limit} OFFSET {$offset}",
            [$now, ...$params],
        );
        $total = (int) $this->db->fetchOne(
            "SELECT COUNT(DISTINCT c.id) FROM customers c JOIN appointments a ON a.customer_id = c.id AND a.business_id = ? WHERE {$where}",
            $params,
        );

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return array<string, mixed>|null */
    public function findCustomer(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM customers WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    public function hasAppointment(int $businessId, int $customerId): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM appointments WHERE business_id = ? AND customer_id = ? LIMIT 1', [$businessId, $customerId]);
    }

    /** @return array<string, mixed> */
    public function stats(int $businessId, int $customerId): array
    {
        return $this->db->fetchAssociative(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(status = 'completed'), 0) AS completed,
                    COALESCE(SUM(status = 'no_show'), 0) AS no_show,
                    COALESCE(SUM(status = 'cancelled'), 0) AS cancelled,
                    COALESCE(SUM(CASE WHEN status = 'completed' THEN COALESCE(total_price_huf, 0) ELSE 0 END), 0) AS spent
             FROM appointments WHERE business_id = ? AND customer_id = ?",
            [$businessId, $customerId],
        ) ?: [];
    }

    public function noShowCount(int $businessId, int $customerId): int
    {
        return (int) $this->db->fetchOne("SELECT COUNT(*) FROM appointments WHERE business_id = ? AND customer_id = ? AND status = 'no_show'", [$businessId, $customerId]);
    }

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public function appointments(int $businessId, int $customerId, int $limit, int $offset): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT a.id, a.starts_at, a.status, s.name AS service_name, st.name AS staff_name, a.total_price_huf AS price_huf, a.notes
             FROM appointments a JOIN services s ON s.id = a.service_id JOIN staff st ON st.id = a.staff_id
             WHERE a.business_id = ? AND a.customer_id = ?
             ORDER BY a.starts_at DESC LIMIT {$limit} OFFSET {$offset}",
            [$businessId, $customerId],
        );
        $total = (int) $this->db->fetchOne('SELECT COUNT(*) FROM appointments WHERE business_id = ? AND customer_id = ?', [$businessId, $customerId]);

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return array<string, mixed>|null */
    public function profile(int $businessId, int $customerId): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM business_customers WHERE business_id = ? AND customer_id = ?', [$businessId, $customerId]);

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function profileByToken(string $token): ?array
    {
        $row = $token === '' ? false : $this->db->fetchAssociative('SELECT * FROM business_customers WHERE unsubscribe_token = ?', [$token]);

        return $row === false ? null : $row;
    }

    public function insertProfile(int $businessId, int $customerId, string $stamp): void
    {
        $this->db->executeStatement(
            'INSERT IGNORE INTO business_customers (business_id, customer_id, created_at, updated_at) VALUES (?, ?, ?, ?)',
            [$businessId, $customerId, $stamp, $stamp],
        );
    }

    /** @param array<string, mixed> $values */
    public function updateProfile(int $id, array $values, string $stamp): void
    {
        if ($values !== []) {
            $this->db->update('business_customers', $values + ['updated_at' => $stamp], ['id' => $id]);
        }
    }

    public function loyaltyBalance(int $businessId, int $customerId): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(SUM(points), 0) FROM loyalty_transactions WHERE business_id = ? AND customer_id = ?', [$businessId, $customerId]);
    }

    /** @return list<array<string, mixed>> */
    public function recentLoyalty(int $businessId, int $customerId, int $limit): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT id, points, reason, note, created_at FROM loyalty_transactions WHERE business_id = ? AND customer_id = ? ORDER BY created_at DESC, id DESC LIMIT {$limit}",
            [$businessId, $customerId],
        );
    }

    /** @return array<string, mixed> */
    public function loyaltySettings(int $businessId): array
    {
        return $this->db->fetchAssociative('SELECT loyalty_enabled, loyalty_reward_points, loyalty_reward_value_huf FROM businesses WHERE id = ?', [$businessId]) ?: [];
    }

    public function businessName(int $businessId): string
    {
        return (string) $this->db->fetchOne('SELECT name FROM businesses WHERE id = ?', [$businessId]);
    }
}
