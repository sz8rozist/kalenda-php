<?php

declare(strict_types=1);

namespace App\Quotes;

use App\Business\BusinessAccess;
use App\Dto\Request\QuoteRequest;
use App\Dto\Request\QuoteStatusRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Invoicing\InvoiceProviderException;
use App\Invoicing\InvoicingRepository;
use App\Invoicing\InvoicingService;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Árajánlatok: a vállalkozó tetszőleges tételekkel állít össze ajánlatot, majd – ha a vevő elfogadta – egy lépésben számlává
 * alakítja. Az ajánlat maga sosem jár bizonylat-kiállítással. Csomag: standalone_invoicing.
 */
final class QuoteService
{
    private const FEATURE = 'standalone_invoicing';

    public function __construct(
        private readonly Connection $db,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly InvoicingRepository $repo,
        private readonly InvoicingService $invoicing,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array{content: list<array<string, mixed>>, page: array<string, int>} */
    public function list(int $businessId, ?string $status, int $page, int $size): array
    {
        $this->authorize($businessId);
        $size = max(1, min(100, $size));
        $page = max(0, $page);
        $where = 'q.business_id = ?' . ($status !== null && $status !== '' ? ' AND q.status = ?' : '');
        $params = $status !== null && $status !== '' ? [$businessId, $status] : [$businessId];
        $total = (int) $this->db->fetchOne("SELECT COUNT(*) FROM quotes q WHERE {$where}", $params);
        $rows = $this->db->fetchAllAssociative(
            "SELECT q.*, c.name AS customer_name, c.email AS customer_email FROM quotes q LEFT JOIN customers c ON c.id = q.customer_id
             WHERE {$where} ORDER BY q.created_at DESC, q.id DESC LIMIT {$size} OFFSET " . ($page * $size),
            $params,
        );

        return [
            'content' => array_map(fn (array $q) => $this->present($q, ['id' => (int) $q['customer_id'], 'name' => $q['customer_name'], 'email' => $q['customer_email']]), $rows),
            'page' => ['size' => $size, 'number' => $page, 'totalElements' => $total, 'totalPages' => (int) ceil($total / $size)],
        ];
    }

    /** @return array<string, mixed> */
    public function create(int $businessId, QuoteRequest $request): array
    {
        $this->authorize($businessId);
        $items = $this->items($request);
        $customer = $this->repo->resolveCustomer((string) $request->customerName, $request->customerEmail, $this->stamp());
        $this->db->insert('quotes', [
            'business_id' => $businessId, 'customer_id' => $customer['id'], 'items' => json_encode($items, JSON_UNESCAPED_UNICODE), 'total_huf' => self::total($items),
            'status' => 'draft', 'valid_until' => $request->validUntil?->format('Y-m-d'), 'created_at' => $this->stamp(), 'updated_at' => $this->stamp(),
        ]);

        return $this->presentFresh($businessId, (int) $this->db->lastInsertId());
    }

    /** @return array<string, mixed> */
    public function update(int $businessId, int $id, QuoteRequest $request): array
    {
        $this->authorize($businessId);
        $quote = $this->find($businessId, $id);
        if ($quote['status'] === 'converted') {
            throw new ApiException(422, 'Számlává alakított ajánlat nem szerkeszthető.');
        }
        $items = $this->items($request);
        $customer = $this->repo->resolveCustomer((string) $request->customerName, $request->customerEmail, $this->stamp());
        $this->db->update('quotes', [
            'customer_id' => $customer['id'], 'items' => json_encode($items, JSON_UNESCAPED_UNICODE), 'total_huf' => self::total($items),
            'valid_until' => $request->validUntil?->format('Y-m-d'), 'updated_at' => $this->stamp(),
        ], ['id' => $id]);

        return $this->presentFresh($businessId, $id);
    }

    /** @return array<string, mixed> */
    public function updateStatus(int $businessId, int $id, QuoteStatusRequest $request): array
    {
        $this->authorize($businessId);
        if ($this->find($businessId, $id)['status'] === 'converted') {
            throw new ApiException(422, 'Számlává alakított ajánlat állapota nem módosítható.');
        }
        $this->db->update('quotes', ['status' => $request->status, 'updated_at' => $this->stamp()], ['id' => $id]);

        return $this->presentFresh($businessId, $id);
    }

    /** Ajánlat → önálló számla / nyugta. A kiállítás hibája 502, az ajánlat ilyenkor változatlan marad. @return array<string, mixed> */
    public function convert(int $businessId, int $id): array
    {
        $this->authorize($businessId);
        $this->plans->requireFeature($businessId, 'own_invoicing');
        $quote = $this->find($businessId, $id);
        if ($quote['status'] === 'converted') {
            throw new ApiException(422, 'Ez az ajánlat már számlává lett alakítva.');
        }
        $business = $this->invoicing->business($businessId) ?? throw ApiException::notFound();
        $customer = $this->repo->customer((int) $quote['customer_id']) ?? throw ApiException::notFound();
        $items = json_decode((string) $quote['items'], true);
        try {
            $invoice = $this->invoicing->issueStandalone($business, $customer, is_array($items) ? $items : [], (int) $quote['total_huf'], null);
        } catch (InvoiceProviderException $e) {
            throw new ApiException(502, 'Nem sikerült számlává alakítani: ' . $e->getMessage());
        }
        $this->db->update('quotes', ['status' => 'converted', 'converted_invoice_id' => $invoice['id'], 'updated_at' => $this->stamp()], ['id' => $id]);

        return $this->presentFresh($businessId, $id);
    }

    public function delete(int $businessId, int $id): void
    {
        $this->authorize($businessId);
        if ($this->find($businessId, $id)['status'] === 'converted') {
            throw new ApiException(422, 'Számlává alakított ajánlat nem törölhető.');
        }
        $this->db->delete('quotes', ['id' => $id]);
    }

    /**
     * @return list<array{name: string, qty: float, unit_price_huf: int, vat: null}>
     */
    private function items(QuoteRequest $request): array
    {
        $items = [];
        foreach ($request->items ?? [] as $i => $row) {
            if (!is_array($row) || trim((string) ($row['name'] ?? '')) === '') {
                throw ApiException::field("items.{$i}.name", 'A mező megadása kötelező.');
            }
            if (mb_strlen((string) $row['name']) > 255) {
                throw ApiException::field("items.{$i}.name", 'A mező mérete legfeljebb 255 karakter lehet.');
            }
            $qty = $row['qty'] ?? null;
            if (!is_numeric($qty) || (float) $qty < 0.01) {
                throw ApiException::field("items.{$i}.qty", 'Az értéknek legalább 0.01 kell lennie.');
            }
            $price = $row['unit_price_huf'] ?? null;
            if (!is_int($price) || $price < 0) {
                throw ApiException::field("items.{$i}.unit_price_huf", 'Az értéknek legalább 0 kell lennie.');
            }
            $items[] = ['name' => trim((string) $row['name']), 'qty' => (float) $qty, 'unit_price_huf' => $price, 'vat' => null];
        }

        return $items;
    }

    /** @param list<array<string, mixed>> $items */
    private static function total(array $items): int
    {
        return (int) array_sum(array_map(static fn (array $i) => (int) round($i['qty'] * $i['unit_price_huf']), $items));
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM quotes WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row !== false ? $row : throw ApiException::notFound(sprintf('No query results for model [App\\Models\\Quote] %d', $id));
    }

    /** @return array<string, mixed> */
    private function presentFresh(int $businessId, int $id): array
    {
        $q = $this->find($businessId, $id);

        return $this->present($q, $this->repo->customer((int) $q['customer_id']));
    }

    /**
     * @param array<string, mixed>      $q
     * @param array<string, mixed>|null $customer
     *
     * @return array<string, mixed>
     */
    private function present(array $q, ?array $customer): array
    {
        $items = json_decode((string) $q['items'], true);

        return [
            'id' => (int) $q['id'],
            'customer' => $customer === null ? null : ['id' => (int) $customer['id'], 'name' => $customer['name'], 'email' => $customer['email']],
            'items' => array_map(static fn (array $i) => ['name' => $i['name'] ?? '', 'qty' => $i['qty'] ?? 1, 'unit_price_huf' => (int) ($i['unit_price_huf'] ?? 0), 'vat' => null], is_array($items) ? $items : []),
            'total_huf' => (int) $q['total_huf'], 'status' => $q['status'], 'valid_until' => $q['valid_until'],
            'converted_invoice_id' => $q['converted_invoice_id'] === null ? null : (int) $q['converted_invoice_id'],
            'created_at' => $q['created_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($q['created_at'])),
        ];
    }

    private function authorize(int $businessId): void
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, self::FEATURE);
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
