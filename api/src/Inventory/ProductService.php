<?php

declare(strict_types=1);

namespace App\Inventory;

use App\Activity\ActivityLogger;
use App\Business\BusinessAccess;
use App\Dto\Request\ProductSaveRequest;
use App\Dto\Request\ProductSellRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Invoicing\InvoicingService;
use App\Register\CashRegister;
use App\Security\CurrentUser;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** Termékek és termékeladás (kézi készletkezelés). A bizonylat-kiállítás az 5e fázisban kapcsolódik be. */
final class ProductService
{
    private const LOGGED = ['name', 'sku', 'price_huf', 'cost_price_huf', 'vat', 'stock_quantity', 'low_stock_threshold', 'is_active'];
    private const VAT_CODES = ['AAM', 'TAM', 'EU', '27%', '18%', '5%', '0%'];

    public function __construct(
        private readonly InventoryRepository $repo,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly CashRegister $register,
        private readonly CurrentUser $currentUser,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly ActivityLogger $activity,
        private readonly InvoicingService $invoicing,
    ) {
    }

    /** @return array<string, mixed> */
    public function list(int $businessId, ?string $search, bool $lowStock, int $page, int $size): array
    {
        $this->access->owned($businessId);
        $size = max(1, min(100, $size));
        $page = max(0, $page);
        $like = $search === null || $search === '' ? null : '%' . addcslashes($search, '%_\\') . '%';
        $result = $this->repo->searchProducts($businessId, $like, $lowStock, $size, $page * $size);

        return [
            'products' => [
                'content' => array_map(fn (array $p) => self::present($p, $this->repo->salesCount((int) $p['id'])), $result['rows']),
                'page' => ['size' => $size, 'number' => $page, 'totalElements' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)],
            ],
            'vat_codes' => self::VAT_CODES,
        ];
    }

    /** @return array<string, mixed> */
    public function show(int $businessId, int $id): array
    {
        $this->access->owned($businessId);

        return self::present($this->find($businessId, $id), $this->repo->salesCount($id));
    }

    /**
     * Létrehozás / módosítás. A név, az ár és a készlet kötelező; a többi mező csak akkor változik, ha a törzsben szerepel.
     *
     * @param list<string> $present
     *
     * @return array<string, mixed>
     */
    public function save(int $businessId, ?int $id, ProductSaveRequest $request, array $present): array
    {
        $this->access->owned($businessId);
        $existing = $id === null ? null : $this->find($businessId, $id);
        $given = static fn (string $f): bool => in_array($f, $present, true);
        $this->validate($businessId, $request, $given, $existing);

        $values = ['name' => $request->name, 'price_huf' => $request->priceHuf, 'stock_quantity' => $request->stockQuantity];
        foreach ([
            'description' => $request->description, 'sku' => $request->sku, 'vat' => $request->vat, 'cost_price_huf' => $request->costPriceHuf,
            'supplier_id' => $request->supplierId, 'package_size' => $request->packageSize, 'package_unit' => $request->packageUnit,
            'low_stock_threshold' => $request->lowStockThreshold,
        ] as $field => $value) {
            if ($given($field)) {
                $values[$field] = is_string($value) && trim($value) === '' ? null : $value;
            }
        }
        if ($request->isActive !== null) {
            $values['is_active'] = (int) $request->isActive;
        }

        if ($existing === null) {
            $id = $this->repo->insertProduct($values + ['business_id' => $businessId], $this->stamp());
        } else {
            $this->repo->updateProduct((int) $id, $values, $this->stamp());
        }

        $row = $this->find($businessId, (int) $id);
        if ($existing === null) {
            $this->activity->record($businessId, 'created', 'Product', (int) $id, 'Termék: ' . $row['name'], ActivityLogger::snapshot($row, self::LOGGED));
        } elseif (($changes = ActivityLogger::diff($existing, $row, self::LOGGED)) !== []) {
            $this->activity->record($businessId, 'updated', 'Product', (int) $id, 'Termék: ' . $row['name'], $changes);
        }

        return self::present($row, $existing === null ? null : $this->repo->salesCount((int) $id));
    }

    /** Eladott termék nem törölhető (csak inaktiválható). @return array<string, mixed> */
    public function delete(int $businessId, int $id): array
    {
        $this->access->owned($businessId);
        $product = $this->find($businessId, $id);
        if ($this->repo->salesCount($id) > 0) {
            $this->repo->updateProduct($id, ['is_active' => 0], $this->stamp());

            return ['deleted' => false, 'data' => self::present($this->find($businessId, $id), null)];
        }
        $this->repo->deleteProduct((int) $product['id']);
        $this->activity->record($businessId, 'deleted', 'Product', $id, 'Termék: ' . $product['name'], ActivityLogger::snapshot($product, self::LOGGED));

        return ['deleted' => true];
    }

    /** Termék eladása: készletcsökkenés, (opcionálisan) pénztári tétel. @return array<string, mixed> */
    public function sell(int $businessId, ProductSellRequest $request): array
    {
        $business = $this->access->owned($businessId);
        $userId = $this->currentUser->user()->getId();
        $saleId = $this->db->transactional(function () use ($businessId, $request, $userId): int {
            $product = $this->repo->findProduct($businessId, (int) $request->productId, true) ?? throw ApiException::notFound('Nem található.');
            $quantity = (int) $request->quantity;
            if ($quantity > (int) $product['stock_quantity']) {
                throw ApiException::field('quantity', 'Nincs elég készleten – jelenleg ' . (int) $product['stock_quantity'] . ' db érhető el.');
            }
            $this->repo->updateProduct((int) $product['id'], ['stock_quantity' => (int) $product['stock_quantity'] - $quantity], $this->stamp());

            $customerId = null;
            if ($request->customerEmail !== null && $request->customerEmail !== '') {
                $customer = $this->repo->customerByEmail($request->customerEmail);
                $customerId = $customer !== null ? (int) $customer['id']
                    : $this->repo->insertCustomer($request->customerEmail, $request->customerName === null || $request->customerName === '' ? $request->customerEmail : $request->customerName, $this->stamp());
            }
            $staffId = $this->repo->staffIdOfUser($businessId, (int) $userId);
            $method = $request->paymentMethod ?? 'cash';
            $total = (int) $product['price_huf'] * $quantity;
            $saleId = $this->repo->insertSale([
                'business_id' => $businessId, 'product_id' => $product['id'], 'customer_id' => $customerId, 'staff_id' => $staffId,
                'quantity' => $quantity, 'unit_price_huf' => $product['price_huf'], 'total_huf' => $total, 'payment_method' => $method, 'sold_at' => $this->stamp(),
            ], $this->stamp());

            if ($request->paymentMethod !== null && $request->paymentMethod !== '' && $this->plans->hasFeature($businessId, 'register') && $total > 0) {
                $this->register->record([
                    'business_id' => $businessId, 'kind' => 'income', 'method' => $request->paymentMethod, 'amount_huf' => $total,
                    'product_sale_id' => $saleId, 'staff_id' => $staffId, 'description' => $product['name'] . ' × ' . $quantity, 'recorded_by' => $userId,
                ]);
            }

            return $saleId;
        });

        // A bizonylat hibája ne vigye el az eladást – a „hiányzó bizonylatok” listából később újrapróbálható.
        $documentError = null;
        try {
            $invoicingBusiness = $this->invoicing->business($businessId);
            if ($invoicingBusiness !== null && $this->invoicing->isAuto($invoicingBusiness)) {
                $fresh = $this->repo->findSale($saleId) ?? [];
                $this->invoicing->issueForSale($saleId, (int) ($fresh['total_huf'] ?? 0), ($fresh['payment_method'] ?? '') !== '' ? (string) $fresh['payment_method'] : 'cash');
            }
        } catch (\Throwable $e) {
            $documentError = $e->getMessage();
        }

        $sale = $this->repo->findSale($saleId) ?? [];
        $product = $this->repo->findProduct($businessId, (int) $sale['product_id']) ?? [];
        unset($business);

        return [
            'sale' => [
                'id' => $saleId, 'product' => ['id' => (int) $product['id'], 'name' => $product['name'], 'stock_quantity' => (int) $product['stock_quantity']],
                'quantity' => (int) $sale['quantity'], 'unit_price_huf' => (int) $sale['unit_price_huf'], 'total_huf' => (int) $sale['total_huf'],
                'payment_method' => $sale['payment_method'], 'invoice_number' => $sale['billingo_invoice_number'],
                'sold_at' => ApiDates::utc(new \DateTimeImmutable($sale['sold_at'])),
            ],
            'document_error' => $documentError,
        ];
    }

    /**
     * @param array<string, mixed> $p
     *
     * @return array<string, mixed>
     */
    public static function present(array $p, ?int $salesCount): array
    {
        $threshold = $p['low_stock_threshold'] === null ? null : (int) $p['low_stock_threshold'];
        $data = [
            'id' => (int) $p['id'], 'name' => $p['name'], 'description' => $p['description'], 'sku' => $p['sku'], 'price_huf' => (int) $p['price_huf'],
            'vat' => $p['vat'], 'cost_price_huf' => $p['cost_price_huf'] === null ? null : (int) $p['cost_price_huf'],
            'supplier_id' => $p['supplier_id'] === null ? null : (int) $p['supplier_id'], 'stock_quantity' => (int) $p['stock_quantity'],
            'open_fraction' => (float) $p['open_fraction'], 'package_size' => $p['package_size'] === null ? null : (float) $p['package_size'],
            'package_unit' => $p['package_unit'], 'low_stock_threshold' => $threshold,
            'is_low_stock' => $threshold !== null && (int) $p['stock_quantity'] <= $threshold, 'is_active' => (bool) $p['is_active'],
        ];
        if ($salesCount !== null) {
            $data['sales_count'] = $salesCount;
        }

        return $data;
    }

    /**
     * @param callable(string): bool    $given
     * @param array<string, mixed>|null $existing
     */
    private function validate(int $businessId, ProductSaveRequest $request, callable $given, ?array $existing): void
    {
        if ($given('supplier_id') && $request->supplierId !== null && $this->repo->findSupplier($businessId, $request->supplierId) === null) {
            throw ApiException::field('supplier_id', 'A kiválasztott beszállító érvénytelen.');
        }
        if ($given('vat') && $request->vat !== null && !in_array($request->vat, self::VAT_CODES, true)) {
            throw ApiException::field('vat', 'A mező értéke érvénytelen.');
        }
        $size = $given('package_size') ? $request->packageSize : ($existing['package_size'] ?? null);
        $unit = $given('package_unit') ? $request->packageUnit : ($existing['package_unit'] ?? null);
        if ($size !== null && ($unit === null || trim((string) $unit) === '')) {
            throw ApiException::field('package_unit', 'A kiszerelés egységét is meg kell adni.');
        }
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        return $this->repo->findProduct($businessId, $id) ?? throw ApiException::notFound('Nem található.');
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
