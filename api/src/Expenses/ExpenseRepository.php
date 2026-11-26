<?php

declare(strict_types=1);

namespace App\Expenses;

use Doctrine\DBAL\Connection;

/** Az `expenses` tábla és a havi összesítők (SQL csak itt). */
final class ExpenseRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM expenses WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public function search(int $businessId, ?string $category, ?string $vendorLike, ?string $from, ?string $to, int $limit, int $offset): array
    {
        $where = 'business_id = ?';
        $params = [$businessId];
        foreach ([['category = ?', $category], ['vendor LIKE ?', $vendorLike], ['expense_date >= ?', $from], ['expense_date <= ?', $to]] as [$sql, $value]) {
            if ($value !== null) {
                $where .= " AND {$sql}";
                $params[] = $value;
            }
        }

        return [
            'rows' => $this->db->fetchAllAssociative("SELECT * FROM expenses WHERE {$where} ORDER BY expense_date DESC, id DESC LIMIT {$limit} OFFSET {$offset}", $params),
            'total' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM expenses WHERE {$where}", $params),
        ];
    }

    /** @param array<string, mixed> $values */
    public function insert(array $values, string $stamp): int
    {
        $this->db->insert('expenses', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function update(int $id, array $values, string $stamp): void
    {
        $this->db->update('expenses', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->delete('expenses', ['id' => $id]);
    }

    /** A kiadások összege az időszakban (a to kizáró határ). */
    public function sumBetween(int $businessId, string $from, string $to): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(SUM(amount_huf), 0) FROM expenses WHERE business_id = ? AND expense_date >= ? AND expense_date < ?', [$businessId, $from, $to]);
    }

    /** Szolgáltatás-bevétel: a bevételnek számító státuszú foglalások teljes ára az időszakban. */
    public function revenueBetween(int $businessId, string $from, string $to): int
    {
        return (int) $this->db->fetchOne(
            "SELECT COALESCE(SUM(total_price_huf), 0) FROM appointments WHERE business_id = ? AND status IN ('completed', 'confirmed') AND starts_at >= ? AND starts_at < ?",
            [$businessId, $from, $to],
        );
    }
}
