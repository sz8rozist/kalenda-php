<?php

declare(strict_types=1);

namespace App\Inventory;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/** A készlet-modul táblái: termékek, eladások, beszállítók, beszerzési rendelések, szolgáltatás-receptek, anyagfogyás (SQL csak itt). */
final class InventoryRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    // ─── Termékek ──────────────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function findProduct(int $businessId, int $id, bool $forUpdate = false): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM products WHERE id = ? AND business_id = ?' . ($forUpdate ? ' FOR UPDATE' : ''), [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public function searchProducts(int $businessId, ?string $like, bool $lowStock, int $limit, int $offset): array
    {
        $where = 'business_id = ?';
        $params = [$businessId];
        if ($like !== null) {
            $where .= ' AND (name LIKE ? OR sku LIKE ?)';
            array_push($params, $like, $like);
        }
        if ($lowStock) {
            $where .= ' AND low_stock_threshold IS NOT NULL AND stock_quantity <= low_stock_threshold';
        }

        return [
            'rows' => $this->db->fetchAllAssociative("SELECT * FROM products WHERE {$where} ORDER BY name LIMIT {$limit} OFFSET {$offset}", $params),
            'total' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM products WHERE {$where}", $params),
        ];
    }

    /** @param array<string, mixed> $values */
    public function insertProduct(array $values, string $stamp): int
    {
        $this->db->insert('products', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function updateProduct(int $id, array $values, string $stamp): void
    {
        $this->db->update('products', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    public function deleteProduct(int $id): void
    {
        $this->db->delete('products', ['id' => $id]);
    }

    public function productExists(int $businessId, int $id): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM products WHERE id = ? AND business_id = ?', [$id, $businessId]);
    }

    public function salesCount(int $productId): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM product_sales WHERE product_id = ?', [$productId]);
    }

    /** Az alacsony készletű, aktív termékek egy beszállítótól (rendelési javaslat). @return list<array<string, mixed>> */
    public function lowStockOf(int $businessId, int $supplierId): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT * FROM products WHERE business_id = ? AND supplier_id = ? AND is_active = 1 AND low_stock_threshold IS NOT NULL AND stock_quantity <= low_stock_threshold ORDER BY name',
            [$businessId, $supplierId],
        );
    }

    // ─── Termékeladás ──────────────────────────────────────────────────────────

    /** @param array<string, mixed> $values */
    public function insertSale(array $values, string $stamp): int
    {
        $this->db->insert('product_sales', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findSale(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM product_sales WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    public function staffIdOfUser(int $businessId, int $userId): ?int
    {
        $id = $this->db->fetchOne('SELECT id FROM staff WHERE business_id = ? AND user_id = ? ORDER BY id LIMIT 1', [$businessId, $userId]);

        return $id === false ? null : (int) $id;
    }

    /** @return array<string, mixed>|null */
    public function customerByEmail(string $email): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM customers WHERE email = ? ORDER BY id LIMIT 1', [$email]);

        return $row === false ? null : $row;
    }

    public function insertCustomer(string $email, string $name, string $stamp): int
    {
        $this->db->insert('customers', ['uuid' => Uuid::v4()->toRfc4122(), 'email' => $email, 'name' => $name, 'created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    // ─── Beszállítók ───────────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function findSupplier(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM suppliers WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public function suppliers(int $businessId): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT s.*, (SELECT COUNT(*) FROM products p WHERE p.supplier_id = s.id) AS products_count, (SELECT COUNT(*) FROM purchase_orders o WHERE o.supplier_id = s.id) AS orders_count
             FROM suppliers s WHERE s.business_id = ? ORDER BY s.is_active DESC, s.name',
            [$businessId],
        );
    }

    /** @param array<string, mixed> $values */
    public function insertSupplier(array $values, string $stamp): int
    {
        $this->db->insert('suppliers', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function updateSupplier(int $id, array $values, string $stamp): void
    {
        $this->db->update('suppliers', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    public function deleteSupplier(int $id): void
    {
        $this->db->delete('suppliers', ['id' => $id]);
    }

    public function supplierHasOrders(int $supplierId): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM purchase_orders WHERE supplier_id = ? LIMIT 1', [$supplierId]);
    }

    // ─── Beszerzési rendelések ─────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function findOrder(int $businessId, int $id, bool $forUpdate = false): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM purchase_orders WHERE id = ? AND business_id = ?' . ($forUpdate ? ' FOR UPDATE' : ''), [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public function searchOrders(int $businessId, ?string $status, int $limit, int $offset): array
    {
        $where = 'business_id = ?' . ($status !== null ? ' AND status = ?' : '');
        $params = $status !== null ? [$businessId, $status] : [$businessId];

        return [
            'rows' => $this->db->fetchAllAssociative("SELECT * FROM purchase_orders WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT {$limit} OFFSET {$offset}", $params),
            'total' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM purchase_orders WHERE {$where}", $params),
        ];
    }

    public function lastOrderNumber(int $businessId, string $prefix): ?string
    {
        $n = $this->db->fetchOne('SELECT number FROM purchase_orders WHERE business_id = ? AND number LIKE ? ORDER BY number DESC LIMIT 1 FOR UPDATE', [$businessId, $prefix . '%']);

        return $n === false ? null : (string) $n;
    }

    /** @param array<string, mixed> $values */
    public function insertOrder(array $values, string $stamp): int
    {
        $this->db->insert('purchase_orders', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function updateOrder(int $id, array $values, string $stamp): void
    {
        $this->db->update('purchase_orders', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function orderItems(int $orderId): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM purchase_order_items WHERE purchase_order_id = ? ORDER BY id', [$orderId]);
    }

    public function deleteOrderItems(int $orderId): void
    {
        $this->db->delete('purchase_order_items', ['purchase_order_id' => $orderId]);
    }

    /** @param array<string, mixed> $values */
    public function insertOrderItem(array $values, string $stamp): void
    {
        $this->db->insert('purchase_order_items', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);
    }

    public function setReceived(int $itemId, int $quantity, string $stamp): void
    {
        $this->db->update('purchase_order_items', ['received_quantity' => $quantity, 'updated_at' => $stamp], ['id' => $itemId]);
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<string, mixed>>
     */
    public function productsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $map = [];
        foreach ($this->db->fetchAllAssociative('SELECT * FROM products WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]) as $p) {
            $map[(int) $p['id']] = $p;
        }

        return $map;
    }

    public function insertExpense(int $businessId, string $category, int $amount, string $date, string $vendor, string $stamp): int
    {
        $this->db->insert('expenses', [
            'business_id' => $businessId, 'category' => $category, 'amount_huf' => $amount, 'expense_date' => $date, 'vendor' => $vendor,
            'is_recurring' => 0, 'created_at' => $stamp, 'updated_at' => $stamp,
        ]);

        return (int) $this->db->lastInsertId();
    }

    // ─── Receptek és anyagfogyás ───────────────────────────────────────────────

    /**
     * A szolgáltatás receptje a termék adataival.
     *
     * @return list<array<string, mixed>>
     */
    public function recipe(int $serviceId): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT m.id, m.product_id, m.quantity, p.name AS product_name, p.package_size, p.package_unit, p.cost_price_huf
             FROM service_materials m LEFT JOIN products p ON p.id = m.product_id WHERE m.service_id = ? ORDER BY m.id',
            [$serviceId],
        );
    }

    /** @param list<array{product_id: int, quantity: string|float}> $lines */
    public function replaceRecipe(int $serviceId, array $lines, string $stamp): void
    {
        $this->db->delete('service_materials', ['service_id' => $serviceId]);
        foreach ($lines as $l) {
            $this->db->insert('service_materials', ['service_id' => $serviceId, 'product_id' => $l['product_id'], 'quantity' => $l['quantity'], 'created_at' => $stamp, 'updated_at' => $stamp]);
        }
    }

    public function claimMaterialsConsumption(int $appointmentId, string $stamp): int
    {
        return (int) $this->db->executeStatement('UPDATE appointments SET materials_consumed_at = ? WHERE id = ? AND materials_consumed_at IS NULL', [$stamp, $appointmentId]);
    }

    /** @param array<string, mixed> $values */
    public function insertConsumption(array $values, string $stamp): void
    {
        $this->db->insert('material_consumptions', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);
    }

    /** Lezárt, de anyagfogyásban még nem szereplő foglalások (tömeges lezárás után). @return list<int> */
    public function pendingConsumptionIds(string $since): array
    {
        return array_map('intval', $this->db->fetchFirstColumn(
            "SELECT a.id FROM appointments a WHERE a.status = 'completed' AND a.ends_at >= ? AND a.materials_consumed_at IS NULL",
            [$since],
        ));
    }
}
