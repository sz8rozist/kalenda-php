<?php

declare(strict_types=1);

namespace App\Invoicing;

use App\Business\BusinessAccess;
use App\Dto\Request\InvoicingSettingsRequest;
use App\Dto\Request\MarkPaidRequest;
use App\Dto\Request\StandaloneInvoiceRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Register\CashRegister;
use App\Security\CurrentUser;
use App\Security\LaravelCrypt;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Számlázás a vállalkozó felületén: a számlázó összekötése (csomag: own_invoicing), önálló számlák / nyugták és kintlévőségek,
 * kézi bizonylat a foglalás hátralékáról. Átmeneti: csak a Billingo; a fizetési emlékeztető a következő körben jön.
 */
final class InvoiceService
{
    private const VAT_CODES = ['AAM', 'TAM', 'EU', '27%', '18%', '5%', '0%'];

    public function __construct(
        private readonly InvoicingRepository $repo,
        private readonly InvoicingService $invoicing,
        private readonly BillingoClient $billingo,
        private readonly SzamlazzHuClient $szamlazz,
        private readonly Receivables $receivables,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly LaravelCrypt $crypt,
        private readonly CashRegister $register,
        private readonly CurrentUser $currentUser,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    // ─── Beállítások ───────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    public function settings(int $businessId): array
    {
        $this->authorizeSettings($businessId);

        return $this->presentSettings($businessId);
    }

    /** @return array<string, mixed> */
    public function updateSettings(int $businessId, InvoicingSettingsRequest $request): array
    {
        $this->authorizeSettings($businessId);
        $business = $this->repo->business($businessId) ?? [];
        $filled = static fn (?string $v): bool => $v !== null && $v !== '';

        $billingoProvider = $request->provider === 'billingo';
        // Bekapcsolni csak teljes konfigurációval lehet – fél-kész beállítás némán elnyelt számlákat jelentene.
        if ($request->enabled) {
            if ($billingoProvider) {
                if (!($filled($request->apiKey) || $filled($business['billingo_api_key'] ?? null)) || (int) $request->blockId === 0) {
                    throw ApiException::field('enabled', 'A Billingo bekapcsolásához API-kulcs és kiválasztott számlatömb szükséges.');
                }
            } elseif (!($filled($request->agentKey) || $filled($business['szamlazzhu_agent_key'] ?? null))) {
                throw ApiException::field('enabled', 'A Számlázz.hu bekapcsolásához Számla Agent kulcs szükséges.');
            }
        }
        if ($request->enabled && $billingoProvider && $request->documentType === 'receipt' && (int) $request->receiptBlockId === 0) {
            throw ApiException::field('enabled', 'Nyugta kiállításához válassz nyugtatömböt (a Billingóban külön nyugtatömb kell).');
        }
        if (!in_array((string) $request->vat, self::VAT_CODES, true)) {
            throw ApiException::field('vat', 'A mező értéke érvénytelen.');
        }

        $values = [
            'billingo_enabled' => (int) $request->enabled, 'invoice_provider' => $request->provider, 'document_type' => $request->documentType,
            'invoice_mode' => $request->invoiceMode ?? 'auto', 'billingo_block_id' => $request->blockId, 'billingo_receipt_block_id' => $request->receiptBlockId,
            'billingo_vat' => $request->vat, 'billingo_auto_send' => (int) $request->autoSend,
            'voucher_vat_mode' => $request->voucherVatMode ?? ($filled($business['voucher_vat_mode'] ?? null) ? $business['voucher_vat_mode'] : 'on_sale'),
            'updated_at' => $this->stamp(),
        ];
        // Üresen hagyott kulcs = a MEGLÉVŐ kulcs marad (a kliens sosem kapja vissza); a mentés titkosítva történik.
        if ($filled($request->apiKey)) {
            $values['billingo_api_key'] = $this->crypt->encrypt((string) $request->apiKey);
        }
        if ($filled($request->agentKey)) {
            $values['szamlazzhu_agent_key'] = $this->crypt->encrypt((string) $request->agentKey);
        }
        $this->db->update('businesses', $values, ['id' => $businessId]);

        return $this->presentSettings($businessId);
    }

    /** Billingo kapcsolat-teszt + számlatömbök (a mentett vagy a most megadott kulccsal). @return list<array<string, mixed>> */
    public function billingoBlocks(int $businessId, ?string $apiKey): array
    {
        $this->authorizeSettings($businessId);
        $key = $apiKey !== null && $apiKey !== '' ? $apiKey : ($this->repo->business($businessId)['billingo_api_key'] ?? null);
        if ($key === null || $key === '') {
            throw ApiException::field('api_key', 'Add meg a Billingo API-kulcsot.');
        }
        try {
            return $this->billingo->documentBlocks((string) $key);
        } catch (\Throwable) {
            throw ApiException::field('api_key', 'A kulcs ellenőrzése sikertelen – ellenőrizd, hogy helyesen másoltad-e be.');
        }
    }

    /** Számlázz.hu Agent-kulcs ellenőrzése (bizonylat kiállítása nélkül). */
    public function testSzamlazz(int $businessId, ?string $agentKey): void
    {
        $this->authorizeSettings($businessId);
        $key = $agentKey !== null && $agentKey !== '' ? $agentKey : ($this->repo->business($businessId)['szamlazzhu_agent_key'] ?? null);
        if ($key === null || $key === '') {
            throw ApiException::field('agent_key', 'Add meg a Számla Agent kulcsot.');
        }
        try {
            $this->szamlazz->testAgentKey((string) $key);
        } catch (\Throwable) {
            throw ApiException::field('agent_key', 'A kulcs ellenőrzése sikertelen – ellenőrizd, hogy helyesen másoltad-e be.');
        }
    }

    // ─── Önálló számlák ────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    public function list(int $businessId, ?string $customer, ?string $dateFrom, ?string $dateTo, ?string $payment, int $page, int $size): array
    {
        $this->access->owned($businessId);
        $business = $this->repo->business($businessId) ?? [];
        $size = max(1, min(100, $size));
        $page = max(0, $page);
        $today = $this->clock->now()->format('Y-m-d');
        $result = $this->repo->searchStandalone(
            $businessId,
            $customer === null || $customer === '' ? null : '%' . addcslashes($customer, '%_\\') . '%',
            $this->date($dateFrom, 'date_from') === null ? null : $dateFrom . ' 00:00:00',
            $this->date($dateTo, 'date_to') === null ? null : (new \DateTimeImmutable((string) $dateTo))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
            in_array($payment, ['unpaid', 'overdue', 'paid'], true) ? $payment : null,
            $today,
            $size,
            $page * $size,
        );

        return [
            'invoices' => [
                'content' => array_map(fn (array $i) => $this->present($i, ['id' => (int) $i['customer_id'], 'name' => $i['customer_name'], 'email' => $i['customer_email']]), $result['rows']),
                'page' => ['size' => $size, 'number' => $page, 'totalElements' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)],
            ],
            'meta' => [
                'invoicing_ready' => $this->invoicing->isReady($business),
                'document_type' => ($business['document_type'] ?? '') ?: 'invoice',
                'receivables' => $this->receivables($businessId, $today),
                'receivable_settings' => ['payment_terms_days' => (int) ($business['payment_terms_days'] ?? 0), 'auto_payment_reminders' => (bool) ($business['auto_payment_reminders'] ?? false)],
                'has_register' => $this->plans->hasFeature($businessId, 'register'),
                'vat_codes' => self::VAT_CODES,
                'default_vat' => ($business['billingo_vat'] ?? '') ?: 'AAM',
            ],
        ];
    }

    /** Önálló számla / nyugta kiállítása. @return array<string, mixed> */
    public function issue(int $businessId, StandaloneInvoiceRequest $request): array
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'own_invoicing');
        $business = $this->repo->business($businessId) ?? [];
        $receipt = $business['document_type'] === 'receipt';
        if (!$receipt && trim((string) $request->customerName) === '') {
            throw ApiException::field('customer_name', 'A mező megadása kötelező.');
        }
        $items = [];
        foreach ($request->items ?? [] as $i => $row) {
            $items[] = $this->item($row, $i);
        }
        $total = (int) array_sum(array_map(static fn (array $i) => (int) round($i['qty'] * $i['unit_price_huf']), $items));
        $customer = $this->repo->resolveCustomer(trim((string) $request->customerName) === '' ? 'Magánszemély' : (string) $request->customerName, $request->customerEmail, $this->stamp());
        // Nyugta és „már kifizetett” számla: fizetettként, a valódi fizetési móddal készül.
        $paidWith = $receipt || $request->alreadyPaid === true ? ($request->paymentMethod ?? 'cash') : null;

        try {
            $invoice = $this->invoicing->issueStandalone($business, $customer, $items, $total, $paidWith, $request->dueDays);
        } catch (InvoiceProviderException $e) {
            throw new ApiException(502, 'Nem sikerült kiállítani a bizonylatot: ' . $e->getMessage());
        }

        return $this->present($invoice, ['id' => (int) $customer['id'], 'name' => $customer['name'], 'email' => $customer['email']]);
    }

    /** @return array<string, mixed> */
    public function markPaid(int $businessId, int $id, MarkPaidRequest $request): array
    {
        $this->access->owned($businessId);
        $invoice = $this->find($businessId, $id);
        if ($invoice['paid_at'] !== null) {
            throw ApiException::field('invoice', 'Ez a számla már ki van fizetve.');
        }
        if ($invoice['cancelled_at'] !== null) {
            throw ApiException::field('invoice', 'Sztornózott számla nem jelölhető kifizetettnek.');
        }
        $today = $this->clock->now()->format('Y-m-d');
        $date = $request->paidDate?->format('Y-m-d') ?? $today;
        if ($date > $today) {
            throw ApiException::field('paid_date', 'A dátum nem lehet a jövőben.');
        }
        $paidAt = $date === $today ? $this->stamp() : $date . ' 12:00:00';

        $this->db->transactional(function () use ($invoice, $request, $paidAt, $businessId): void {
            if ($request->recordInRegister === true && $this->plans->hasFeature($businessId, 'register')) {
                $customer = $this->repo->customer((int) $invoice['customer_id']);
                $this->register->record([
                    'business_id' => $businessId, 'kind' => 'income', 'method' => $request->paymentMethod, 'amount_huf' => $invoice['total_huf'],
                    'description' => 'Számla: ' . (($invoice['number'] ?? '') !== '' ? $invoice['number'] : '#' . $invoice['id']) . ' – ' . ($customer['name'] ?? ''),
                    'recorded_by' => $this->currentUser->user()->getId(), 'paid_at' => $paidAt,
                ]);
            }
            $this->repo->updateStandalone((int) $invoice['id'], ['paid_at' => $paidAt, 'payment_method' => $request->paymentMethod], $this->stamp());
        });

        return $this->presentFresh($businessId, $id);
    }

    /** Kifizetés visszavonása. Az esetleges pénztári tételt a Pénztárban kell törölni. @return array<string, mixed> */
    public function markUnpaid(int $businessId, int $id): array
    {
        $this->access->owned($businessId);
        $this->find($businessId, $id);
        $this->repo->updateStandalone($id, ['paid_at' => null, 'payment_method' => null], $this->stamp());

        return $this->presentFresh($businessId, $id);
    }

    /** Fizetési emlékeztető a vevőnek (kézi). @return array<string, mixed> */
    public function remind(int $businessId, int $id): array
    {
        $this->access->owned($businessId);
        $this->receivables->sendReminder($this->find($businessId, $id));

        return $this->presentFresh($businessId, $id);
    }

    /** @return array<string, int|bool> */
    public function updateReceivableSettings(int $businessId, int $paymentTermsDays, bool $autoReminders): array
    {
        $this->access->owned($businessId);
        if ($paymentTermsDays < 0 || $paymentTermsDays > 365) {
            throw ApiException::field('payment_terms_days', 'Az értéknek 0 és 365 között kell lennie.');
        }
        $this->db->update('businesses', ['payment_terms_days' => $paymentTermsDays, 'auto_payment_reminders' => (int) $autoReminders, 'updated_at' => $this->stamp()], ['id' => $businessId]);

        return ['payment_terms_days' => $paymentTermsDays, 'auto_payment_reminders' => $autoReminders];
    }

    // ─── Foglalás-bizonylat ────────────────────────────────────────────────────

    /** Kézi bizonylat a foglalás hátralékáról – amikor a fizetés helyben történt. @return array<string, mixed> */
    public function issueForAppointment(int $businessId, int $appointmentId, ?string $method, ?string $kind): array
    {
        $this->access->owned($businessId);
        $appointment = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ? AND business_id = ?', [$appointmentId, $businessId]);
        if ($appointment === false) {
            throw ApiException::notFound('Nem található.');
        }
        $business = $this->repo->business($businessId) ?? [];
        if ($this->invoicing->remainingInvoiceableAmount($appointment) <= 0) {
            throw ApiException::field('appointment', 'Erre a foglalásra már a teljes összegről ki lett állítva a bizonylat.');
        }
        if (!$this->invoicing->isReady($business)) {
            throw ApiException::field('appointment', 'A számlázás nincs beállítva.');
        }
        try {
            $invoice = $this->invoicing->issueForAppointment($appointmentId, $this->invoicing->remainingInvoiceableAmount($appointment), $method !== null && $method !== '' ? $method : 'card', null, $kind);
        } catch (InvoiceProviderException $e) {
            throw new ApiException(502, 'Nem sikerült kiállítani a bizonylatot: ' . $e->getMessage());
        }
        if ($invoice === null) {
            throw ApiException::field('appointment', 'Nem sikerült kiállítani a bizonylatot – ellenőrizd a foglalás adatait (van-e hozzárendelt ügyfél).');
        }

        return self::presentAppointmentInvoice($invoice);
    }

    /**
     * @param array<string, mixed> $i
     *
     * @return array<string, mixed>
     */
    public static function presentAppointmentInvoice(array $i): array
    {
        return [
            'id' => (int) $i['id'], 'kind' => $i['kind'], 'role' => $i['role'], 'number' => $i['number'], 'amount_huf' => (int) $i['amount_huf'],
            'provider' => $i['provider'], 'payment_method' => $i['payment_method'],
            'cancelled_at' => $i['cancelled_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($i['cancelled_at'])), 'cancel_number' => $i['cancel_number'],
            'created_at' => $i['created_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($i['created_at'])),
        ];
    }

    // ─── Segédek ───────────────────────────────────────────────────────────────

    private function appointmentBusiness(int $appointmentId): int
    {
        return (int) $this->db->fetchOne('SELECT business_id FROM appointments WHERE id = ?', [$appointmentId]);
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        return $this->repo->findStandalone($businessId, $id) ?? throw ApiException::notFound('Nem található.');
    }

    /** @return array<string, mixed> */
    private function presentFresh(int $businessId, int $id): array
    {
        $invoice = $this->find($businessId, $id);
        $c = $this->repo->customer((int) $invoice['customer_id']);

        return $this->present($invoice, $c === null ? null : ['id' => (int) $c['id'], 'name' => $c['name'], 'email' => $c['email']]);
    }

    /**
     * @param array<string, mixed>      $i
     * @param array<string, mixed>|null $customer
     *
     * @return array<string, mixed>
     */
    private function present(array $i, ?array $customer): array
    {
        $items = json_decode((string) $i['items'], true);
        $utc = static fn (?string $v) => $v === null ? null : ApiDates::utc(new \DateTimeImmutable($v));

        return [
            'id' => (int) $i['id'], 'kind' => $i['kind'], 'number' => $i['number'], 'provider' => $i['provider'], 'customer' => $customer,
            'items' => array_map(static fn (array $it) => ['name' => $it['name'] ?? '', 'qty' => $it['qty'] ?? 1, 'unit_price_huf' => (int) ($it['unit_price_huf'] ?? 0), 'vat' => $it['vat'] ?? null], is_array($items) ? $items : []),
            'total_huf' => (int) $i['total_huf'], 'issued_at' => $utc($i['issued_at']), 'due_date' => $i['due_date'], 'paid_at' => $utc($i['paid_at']),
            'payment_method' => $i['payment_method'], 'payment_state' => $this->paymentState($i), 'reminder_count' => (int) $i['reminder_count'],
            'last_reminder_at' => $utc($i['last_reminder_at']), 'cancelled_at' => $utc($i['cancelled_at']), 'cancel_number' => $i['cancel_number'],
        ];
    }

    /** @param array<string, mixed> $i */
    private function paymentState(array $i): string
    {
        return match (true) {
            $i['cancelled_at'] !== null => 'cancelled',
            $i['paid_at'] !== null => 'paid',
            $i['due_date'] !== null && $i['due_date'] < $this->clock->now()->format('Y-m-d') => 'overdue',
            default => 'unpaid',
        };
    }

    /** @return array<string, int> */
    private function receivables(int $businessId, string $today): array
    {
        $row = $this->db->fetchAssociative(
            "SELECT COALESCE(SUM(total_huf), 0) AS os, COUNT(*) AS oc,
                    COALESCE(SUM(CASE WHEN due_date < ? THEN total_huf END), 0) AS ods, COALESCE(SUM(due_date < ?), 0) AS odc
             FROM standalone_invoices WHERE business_id = ? AND paid_at IS NULL AND cancelled_at IS NULL AND kind = 'invoice'",
            [$today, $today, $businessId],
        ) ?: [];

        return ['outstanding_huf' => (int) ($row['os'] ?? 0), 'outstanding_count' => (int) ($row['oc'] ?? 0), 'overdue_huf' => (int) ($row['ods'] ?? 0), 'overdue_count' => (int) ($row['odc'] ?? 0)];
    }

    /**
     * @param mixed $row
     *
     * @return array{name: string, qty: float, unit_price_huf: int, vat: ?string}
     */
    private function item(mixed $row, int $i): array
    {
        if (!is_array($row) || trim((string) ($row['name'] ?? '')) === '') {
            throw ApiException::field("items.{$i}.name", 'A mező megadása kötelező.');
        }
        $qty = $row['qty'] ?? null;
        if (!is_numeric($qty) || (float) $qty <= 0) {
            throw ApiException::field("items.{$i}.qty", 'Az értéknek nagyobbnak kell lennie, mint 0.');
        }
        $price = $row['unit_price_huf'] ?? null;
        if (!is_int($price) || $price < 0) {
            throw ApiException::field("items.{$i}.unit_price_huf", 'Az értéknek legalább 0 kell lennie.');
        }
        $vat = $row['vat'] ?? null;
        if ($vat !== null && $vat !== '' && !in_array($vat, self::VAT_CODES, true)) {
            throw ApiException::field("items.{$i}.vat", 'A mező értéke érvénytelen.');
        }

        return ['name' => trim((string) $row['name']), 'qty' => (float) $qty, 'unit_price_huf' => $price, 'vat' => $vat === '' ? null : $vat];
    }

    /** @return array<string, mixed> */
    private function presentSettings(int $businessId): array
    {
        $b = $this->db->fetchAssociative('SELECT * FROM businesses WHERE id = ?', [$businessId]) ?: [];

        return [
            'enabled' => (bool) $b['billingo_enabled'], 'provider' => ($b['invoice_provider'] ?? '') ?: 'billingo', 'document_type' => ($b['document_type'] ?? '') ?: 'invoice',
            'invoice_mode' => ($b['invoice_mode'] ?? '') ?: 'auto', 'has_api_key' => ($b['billingo_api_key'] ?? '') !== '', 'has_agent_key' => ($b['szamlazzhu_agent_key'] ?? '') !== '',
            'block_id' => $b['billingo_block_id'] === null ? null : (int) $b['billingo_block_id'],
            'receipt_block_id' => $b['billingo_receipt_block_id'] === null ? null : (int) $b['billingo_receipt_block_id'],
            'vat' => ($b['billingo_vat'] ?? '') ?: 'AAM', 'auto_send' => (bool) $b['billingo_auto_send'], 'voucher_vat_mode' => ($b['voucher_vat_mode'] ?? '') ?: 'on_sale',
            'vat_codes' => self::VAT_CODES,
        ];
    }

    private function date(?string $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (\DateTimeImmutable::createFromFormat('!Y-m-d', $value) === false) {
            throw ApiException::field($field, 'A mező értéke érvénytelen.');
        }

        return $value;
    }

    private function authorizeSettings(int $businessId): void
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'own_invoicing');
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
