<?php

declare(strict_types=1);

namespace App\Inventory;

use App\Activity\ActivityLogger;
use App\Business\BusinessAccess;
use App\Dto\Request\OrderSaveRequest;
use App\Dto\Request\SupplierSaveRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** Beszerzés (csomag: purchasing): beszállítók, beszerzési rendelések, bevételezés (készletnövelés + anyagköltség-kiadás). */
final class PurchasingService
{
    public function __construct(
        private readonly InventoryRepository $repo,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly ActivityLogger $activity,
    ) {
    }

    // ─── Beszállítók ───────────────────────────────────────────────────────────

    /** @return list<array<string, mixed>> */
    public function suppliers(int $businessId): array
    {
        $this->authorize($businessId);

        return array_map(fn (array $s) => $this->presentSupplier($s, (int) $s['products_count'], (int) $s['orders_count']), $this->repo->suppliers($businessId));
    }

    /** @param list<string> $present @return array<string, mixed> */
    public function saveSupplier(int $businessId, ?int $id, SupplierSaveRequest $request, array $present): array
    {
        $this->authorize($businessId);
        $existing = $id === null ? null : $this->findSupplier($businessId, $id);
        $given = static fn (string $f): bool => in_array($f, $present, true);
        $values = ['name' => $request->name, 'is_active' => (int) ($request->isActive ?? true)];
        foreach (['contact_name' => $request->contactName, 'email' => $request->email, 'phone' => $request->phone, 'tax_number' => $request->taxNumber, 'note' => $request->note] as $f => $v) {
            if ($given($f)) {
                $values[$f] = $v === null || trim($v) === '' ? null : $v;
            }
        }
        if ($existing === null) {
            $id = $this->repo->insertSupplier($values + ['business_id' => $businessId], $this->stamp());
        } else {
            $this->repo->updateSupplier((int) $id, $values, $this->stamp());
        }

        return $this->presentSupplier($this->findSupplier($businessId, (int) $id), null, null);
    }

    /** Megrendelt beszállító csak inaktiválható. @return array<string, mixed> */
    public function deleteSupplier(int $businessId, int $id): array
    {
        $this->authorize($businessId);
        $this->findSupplier($businessId, $id);
        if ($this->repo->supplierHasOrders($id)) {
            $this->repo->updateSupplier($id, ['is_active' => 0], $this->stamp());

            return ['deleted' => false, 'data' => $this->presentSupplier($this->findSupplier($businessId, $id), null, null)];
        }
        $this->repo->deleteSupplier($id);

        return ['deleted' => true];
    }

    /** Rendelési javaslat: az alacsony készletű termékek. @return list<array<string, mixed>> */
    public function suggestions(int $businessId, int $supplierId): array
    {
        $this->authorize($businessId);
        $this->findSupplier($businessId, $supplierId);

        return array_map(static fn (array $p) => [
            'product_id' => (int) $p['id'], 'description' => $p['name'],
            'quantity' => max(1, (int) $p['low_stock_threshold'] * 2 - (int) $p['stock_quantity']), 'unit_cost_huf' => (int) ($p['cost_price_huf'] ?? 0),
        ], $this->repo->lowStockOf($businessId, $supplierId));
    }

    // ─── Rendelések ────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    public function listOrders(int $businessId, ?string $status, int $page, int $size): array
    {
        $this->authorize($businessId);
        $size = max(1, min(100, $size));
        $page = max(0, $page);
        $result = $this->repo->searchOrders($businessId, $status === '' ? null : $status, $size, $page * $size);

        return [
            'content' => array_map($this->presentOrder(...), $result['rows']),
            'page' => ['size' => $size, 'number' => $page, 'totalElements' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)],
        ];
    }

    /** @return array<string, mixed> */
    public function showOrder(int $businessId, int $id): array
    {
        $this->authorize($businessId);

        return $this->presentOrder($this->findOrder($businessId, $id));
    }

    /** @return array<string, mixed> */
    public function saveOrder(int $businessId, ?int $id, OrderSaveRequest $request): array
    {
        $this->authorize($businessId);
        $this->validateOrder($businessId, $request);
        if ($id !== null && !$this->isEditable($this->findOrder($businessId, $id))) {
            throw ApiException::field('order', 'Bevételezett vagy sztornózott rendelés már nem módosítható.');
        }

        $orderId = $this->db->transactional(function () use ($businessId, $id, $request): int {
            $total = 0;
            foreach ($request->items ?? [] as $line) {
                $total += (int) $line['quantity'] * (int) $line['unit_cost_huf'];
            }
            $values = [
                'supplier_id' => $request->supplierId, 'expected_date' => $request->expectedDate?->format('Y-m-d'),
                'note' => $request->note === '' ? null : $request->note, 'total_huf' => $total,
            ];
            if ($id === null) {
                $id = $this->repo->insertOrder($values + ['business_id' => $businessId, 'number' => $this->nextNumber($businessId), 'status' => 'draft'], $this->stamp());
            } else {
                $this->repo->updateOrder($id, $values, $this->stamp());
            }
            $this->repo->deleteOrderItems($id);
            foreach ($request->items ?? [] as $line) {
                $this->repo->insertOrderItem([
                    'purchase_order_id' => $id, 'product_id' => $line['product_id'] ?? null, 'description' => $line['description'],
                    'quantity' => (int) $line['quantity'], 'unit_cost_huf' => (int) $line['unit_cost_huf'],
                ], $this->stamp());
            }

            return $id;
        });

        return $this->presentOrder($this->findOrder($businessId, $orderId));
    }

    /** @return array<string, mixed> */
    public function markOrdered(int $businessId, int $id): array
    {
        $this->authorize($businessId);
        $order = $this->findOrder($businessId, $id);
        if ($order['status'] !== 'draft') {
            throw ApiException::field('order', 'Csak piszkozat rendelés adható le.');
        }
        $this->repo->updateOrder($id, ['status' => 'ordered', 'order_date' => $order['order_date'] ?? $this->clock->now()->format('Y-m-d')], $this->stamp());
        $this->activity->record($businessId, 'updated', 'PurchaseOrder', $id, 'Beszerzés ' . $order['number'], ['status' => ['old' => 'draft', 'new' => 'ordered']]);

        return $this->presentOrder($this->findOrder($businessId, $id));
    }

    /** @return array<string, mixed> */
    public function cancel(int $businessId, int $id): array
    {
        $this->authorize($businessId);
        $order = $this->findOrder($businessId, $id);
        if (!$this->isEditable($order)) {
            throw ApiException::field('order', 'Bevételezett rendelés nem sztornózható.');
        }
        $this->repo->updateOrder($id, ['status' => 'cancelled'], $this->stamp());
        $this->activity->record($businessId, 'updated', 'PurchaseOrder', $id, 'Beszerzés ' . $order['number'], ['status' => ['old' => $order['status'], 'new' => 'cancelled']]);

        return $this->presentOrder($this->findOrder($businessId, $id));
    }

    /**
     * Bevételezés: a kapott mennyiség (alapból a rendelt) növeli a készletet, frissíti a beszerzési árat, és – ha a csomag tartalmazza
     * a kiadásokat – anyagköltség-kiadás készül.
     *
     * @param array<int|string, mixed> $received sor-azonosító => kapott mennyiség
     *
     * @return array<string, mixed>
     */
    public function receive(int $businessId, int $id, array $received): array
    {
        $this->authorize($businessId);
        $this->db->transactional(function () use ($businessId, $id, $received): void {
            $order = $this->repo->findOrder($businessId, $id, true) ?? throw ApiException::notFound('Nem található.');
            if (!$this->isEditable($order)) {
                throw ApiException::field('order', 'Ez a rendelés már bevételezve vagy sztornózva van.');
            }
            $supplier = $this->repo->findSupplier($businessId, (int) $order['supplier_id']);
            $value = 0;
            foreach ($this->repo->orderItems($id) as $item) {
                $quantity = max(0, (int) ($received[$item['id']] ?? $item['quantity']));
                $this->repo->setReceived((int) $item['id'], $quantity, $this->stamp());
                $value += $quantity * (int) $item['unit_cost_huf'];
                if ($item['product_id'] !== null) {
                    $product = $this->repo->findProduct($businessId, (int) $item['product_id'], true);
                    if ($product !== null) {
                        $this->repo->updateProduct((int) $product['id'], [
                            'stock_quantity' => (int) $product['stock_quantity'] + $quantity, 'cost_price_huf' => (int) $item['unit_cost_huf'],
                        ], $this->stamp());
                    }
                }
            }
            $expenseId = null;
            if ($value > 0 && $this->plans->hasFeature($businessId, 'expenses')) {
                $expenseId = $this->repo->insertExpense($businessId, 'anyagköltség', $value, $this->clock->now()->format('Y-m-d'), ($supplier['name'] ?? '') . ' (' . $order['number'] . ')', $this->stamp());
            }
            $this->repo->updateOrder($id, ['status' => 'received', 'received_at' => $this->stamp(), 'total_huf' => $value, 'expense_id' => $expenseId], $this->stamp());
        });

        $received = $this->findOrder($businessId, $id);
        $this->activity->record($businessId, 'updated', 'PurchaseOrder', $id, 'Beszerzés ' . $received['number'], ['status' => ['old' => 'ordered', 'new' => 'received'], 'total_huf' => ['old' => null, 'new' => (int) $received['total_huf']]]);

        return $this->presentOrder($received);
    }

    private function nextNumber(int $businessId): string
    {
        $prefix = 'BR-' . $this->clock->now()->format('Y') . '-';
        $last = $this->repo->lastOrderNumber($businessId, $prefix);
        $next = $last === null ? 1 : (int) substr($last, strlen($prefix)) + 1;

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    private function validateOrder(int $businessId, OrderSaveRequest $request): void
    {
        if ($this->repo->findSupplier($businessId, (int) $request->supplierId) === null) {
            throw ApiException::field('supplier_id', 'A kiválasztott beszállító érvénytelen.');
        }
        foreach ($request->items ?? [] as $i => $line) {
            if (!is_array($line)) {
                throw ApiException::field("items.{$i}", 'A mező értéke érvénytelen.');
            }
            if (trim((string) ($line['description'] ?? '')) === '') {
                throw ApiException::field("items.{$i}.description", 'A mező megadása kötelező.');
            }
            if (!isset($line['quantity']) || !is_int($line['quantity']) || $line['quantity'] < 1) {
                throw ApiException::field("items.{$i}.quantity", 'Az értéknek legalább 1 kell lennie.');
            }
            if (!isset($line['unit_cost_huf']) || !is_int($line['unit_cost_huf']) || $line['unit_cost_huf'] < 0) {
                throw ApiException::field("items.{$i}.unit_cost_huf", 'Az értéknek legalább 0 kell lennie.');
            }
            if (($line['product_id'] ?? null) !== null && (!is_int($line['product_id']) || !$this->repo->productExists($businessId, $line['product_id']))) {
                throw ApiException::field("items.{$i}.product_id", 'A kiválasztott termék érvénytelen.');
            }
        }
    }

    /** @param array<string, mixed> $order */
    private function isEditable(array $order): bool
    {
        return in_array($order['status'], ['draft', 'ordered'], true);
    }

    /**
     * @param array<string, mixed> $o
     *
     * @return array<string, mixed>
     */
    private function presentOrder(array $o): array
    {
        $items = $this->repo->orderItems((int) $o['id']);
        $products = $this->repo->productsByIds(array_values(array_unique(array_map('intval', array_filter(array_column($items, 'product_id'))))));
        $supplier = $this->repo->findSupplier((int) $o['business_id'], (int) $o['supplier_id']);

        return [
            'id' => (int) $o['id'], 'business_id' => (int) $o['business_id'], 'supplier_id' => (int) $o['supplier_id'], 'number' => $o['number'], 'status' => $o['status'],
            'order_date' => $o['order_date'], 'expected_date' => $o['expected_date'],
            'received_at' => $o['received_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($o['received_at'])),
            'total_huf' => (int) $o['total_huf'], 'note' => $o['note'], 'expense_id' => $o['expense_id'] === null ? null : (int) $o['expense_id'],
            'created_at' => ApiDates::utc(new \DateTimeImmutable($o['created_at'])), 'updated_at' => ApiDates::utc(new \DateTimeImmutable($o['updated_at'])),
            'supplier' => $supplier === null ? null : ['id' => (int) $supplier['id'], 'name' => $supplier['name']],
            'items' => array_map(static fn (array $i) => [
                'id' => (int) $i['id'], 'purchase_order_id' => (int) $i['purchase_order_id'], 'product_id' => $i['product_id'] === null ? null : (int) $i['product_id'],
                'description' => $i['description'], 'quantity' => (int) $i['quantity'], 'received_quantity' => $i['received_quantity'] === null ? null : (int) $i['received_quantity'],
                'unit_cost_huf' => (int) $i['unit_cost_huf'],
                'product' => $i['product_id'] === null || !isset($products[(int) $i['product_id']]) ? null : [
                    'id' => (int) $i['product_id'], 'name' => $products[(int) $i['product_id']]['name'], 'stock_quantity' => (int) $products[(int) $i['product_id']]['stock_quantity'],
                ],
            ], $items),
        ];
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array<string, mixed>
     */
    private function presentSupplier(array $s, ?int $products, ?int $orders): array
    {
        $data = [
            'id' => (int) $s['id'], 'business_id' => (int) $s['business_id'], 'name' => $s['name'], 'contact_name' => $s['contact_name'], 'email' => $s['email'],
            'phone' => $s['phone'], 'tax_number' => $s['tax_number'], 'note' => $s['note'], 'is_active' => (bool) $s['is_active'],
            'created_at' => ApiDates::utc(new \DateTimeImmutable($s['created_at'])), 'updated_at' => ApiDates::utc(new \DateTimeImmutable($s['updated_at'])),
        ];
        if ($products !== null) {
            $data['products_count'] = $products;
            $data['purchase_orders_count'] = $orders;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function findSupplier(int $businessId, int $id): array
    {
        return $this->repo->findSupplier($businessId, $id) ?? throw ApiException::notFound('Nem található.');
    }

    /** @return array<string, mixed> */
    private function findOrder(int $businessId, int $id): array
    {
        return $this->repo->findOrder($businessId, $id) ?? throw ApiException::notFound('Nem található.');
    }

    private function authorize(int $businessId): void
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'purchasing');
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
