<?php

declare(strict_types=1);

namespace App\Invoicing;

use App\Business\BusinessAccess;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Register\CashRegister;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Az automatikusan kiállított bizonylatok listája, a hiányzók, és a kiállított bizonylatok kezelése (sztornó, PDF, NAV-állapot,
 * újrapróbálás). A bizonylatot a típusa (appointment | standalone | pass | sale) és az azonosítója adja meg – mindig ennek a
 * vállalkozásnak a bizonylatai közül.
 */
final class DocumentService
{
    private const LIMIT = 100;
    /** Csak az utolsó 60 napot nézzük: a bekapcsolás előtti régi fizetésekről nem kérünk utólag bizonylatot. */
    public const MISSING_WINDOW_DAYS = 60;

    public function __construct(
        private readonly BusinessAccess $access,
        private readonly InvoicingService $invoicing,
        private readonly InvoicingRepository $repo,
        private readonly CashRegister $register,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    // ─── Automatikus bizonylatok ─────────────────────────────────

    /** @return list<array<string, mixed>> */
    public function auto(int $businessId): array
    {
        $this->access->owned($businessId);
        $business = $this->invoicing->business($businessId) ?? [];
        $rows = [];
        foreach ($this->db->fetchAllAssociative(
            'SELECT i.*, c.name AS customer_name, s.name AS service_name FROM appointment_invoices i
             JOIN appointments a ON a.id = i.appointment_id LEFT JOIN customers c ON c.id = a.customer_id LEFT JOIN services s ON s.id = a.service_id
             WHERE a.business_id = ? ORDER BY i.created_at DESC, i.id DESC LIMIT ' . self::LIMIT,
            [$businessId],
        ) as $i) {
            $rows[] = [
                'type' => 'appointment', 'id' => (int) $i['id'], 'date' => $this->local($i['created_at']), 'cancelled' => $i['cancelled_at'] !== null,
                'cancel_number' => $i['cancel_number'], 'kind' => $i['kind'], 'role' => $i['role'], 'number' => $i['number'], 'amount_huf' => (int) $i['amount_huf'],
                'payment_method' => $i['payment_method'], 'customer' => $i['customer_name'], 'description' => $i['service_name'], 'appointment_id' => (int) $i['appointment_id'],
            ];
        }
        foreach ($this->db->fetchAllAssociative(
            'SELECT p.*, t.name AS type_name, t.price_huf, c.name AS customer_name FROM customer_passes p
             LEFT JOIN pass_types t ON t.id = p.pass_type_id LEFT JOIN customers c ON c.id = p.customer_id
             WHERE p.business_id = ? AND p.billingo_invoice_number IS NOT NULL ORDER BY p.created_at DESC, p.id DESC LIMIT ' . self::LIMIT,
            [$businessId],
        ) as $p) {
            [, $kind] = self::itemDocumentType($business, $p['invoice_provider'], $p['invoice_kind']);
            $rows[] = [
                'type' => 'pass', 'id' => (int) $p['id'], 'date' => $this->local($p['created_at']), 'cancelled' => $p['invoice_cancelled_at'] !== null,
                'cancel_number' => $p['invoice_cancel_number'], 'kind' => $kind, 'role' => 'full', 'number' => $p['billingo_invoice_number'],
                'amount_huf' => (int) ($p['price_huf'] ?? 0), 'payment_method' => $p['payment_method'] ?? ($p['source'] === 'desk' ? null : 'online'),
                'customer' => $p['customer_name'] ?? $p['purchaser_email'], 'description' => $p['type_name'], 'appointment_id' => null,
            ];
        }
        foreach ($this->db->fetchAllAssociative(
            'SELECT s.*, pr.name AS product_name, c.name AS customer_name FROM product_sales s
             LEFT JOIN products pr ON pr.id = s.product_id LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.business_id = ? AND s.billingo_invoice_number IS NOT NULL ORDER BY s.sold_at DESC, s.id DESC LIMIT ' . self::LIMIT,
            [$businessId],
        ) as $s) {
            [, $kind] = self::itemDocumentType($business, $s['invoice_provider'], $s['invoice_kind']);
            $rows[] = [
                'type' => 'sale', 'id' => (int) $s['id'], 'date' => $this->local($s['sold_at']), 'cancelled' => $s['invoice_cancelled_at'] !== null,
                'cancel_number' => $s['invoice_cancel_number'], 'kind' => $kind, 'role' => 'full', 'number' => $s['billingo_invoice_number'],
                'amount_huf' => (int) $s['total_huf'], 'payment_method' => $s['payment_method'], 'customer' => $s['customer_name'], 'description' => $s['product_name'], 'appointment_id' => null,
            ];
        }
        usort($rows, static fn (array $a, array $b) => strcmp((string) $b['date'], (string) $a['date']));

        return array_slice($rows, 0, self::LIMIT);
    }

    // ─── Hiányzó bizonylatok ─────────────────────────────────────

    /** @return list<array<string, mixed>> */
    public function missing(int $businessId): array
    {
        $this->access->owned($businessId);

        return $this->missingFor($this->invoicing->business($businessId) ?? []);
    }

    /**
     * Belső hívásra (pl. az ütemezett napi összefoglaló): a hiányzó bizonylatok jogosultság-ellenőrzés nélkül.
     *
     * @param array<string, mixed> $business
     *
     * @return list<array<string, mixed>>
     */
    public function missingFor(array $business): array
    {
        if ($business === [] || !$this->invoicing->isReady($business)) {
            return [];
        }
        $id = (int) $business['id'];
        $sinceDate = $this->clock->now()->modify('-' . self::MISSING_WINDOW_DAYS . ' days')->format('Y-m-d 00:00:00');
        $items = [];

        // 1) Online (Stripe) fizetés bizonylat nélkül.
        foreach ($this->db->fetchAllAssociative(
            "SELECT a.* FROM appointments a WHERE a.business_id = ? AND a.payment_status = 'paid' AND a.paid_at >= ? AND a.payment_amount_huf > 0
               AND NOT EXISTS (SELECT 1 FROM appointment_invoices i WHERE i.appointment_id = a.id AND i.cancelled_at IS NULL AND (i.payment_method = 'online' OR i.payment_method IS NULL))",
            [$id, $sinceDate],
        ) as $a) {
            if ($this->invoicing->remainingInvoiceableAmount($a) > 0) {
                $items[] = $this->appointmentItem($a, 'online:' . $a['id'], (int) ($a['payment_amount_huf'] ?? 0), 'online', (string) ($a['paid_at'] ?? $this->stamp()));
            }
        }
        // 2) Pénztárban átvett foglalás-hátralék bizonylat nélkül.
        foreach ($this->db->fetchAllAssociative(
            "SELECT p.* FROM payments p WHERE p.business_id = ? AND p.kind = 'income' AND p.appointment_id IS NOT NULL AND p.paid_at >= ?
               AND NOT EXISTS (SELECT 1 FROM appointment_invoices i WHERE i.payment_id = p.id AND i.cancelled_at IS NULL)",
            [$id, $sinceDate],
        ) as $p) {
            $appointment = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ?', [$p['appointment_id']]);
            if ($appointment !== false && $this->invoicing->remainingInvoiceableAmount($appointment) > 0) {
                $items[] = $this->appointmentItem($appointment, 'payment:' . $p['id'], $this->paymentInvoiceAmount($p, $appointment), (string) $p['method'], (string) $p['paid_at']);
            }
        }
        // 3) Többcélú utalvánnyal fedezett, megtartott foglalás, amit még nem számláztunk.
        if (($business['voucher_vat_mode'] ?? '') === 'on_redemption') {
            foreach ($this->db->fetchAllAssociative(
                "SELECT * FROM appointments WHERE business_id = ? AND status = 'completed' AND customer_pass_id IS NOT NULL AND starts_at >= ?",
                [$id, $sinceDate],
            ) as $a) {
                $remaining = $this->invoicing->remainingInvoiceableAmount($a);
                if ($this->invoicing->isVoucherInvoicedOnRedemption($a) && $remaining > 0 && $this->register->amountDue($a) === 0
                    && $this->db->fetchOne("SELECT 1 FROM payments WHERE appointment_id = ? AND kind = 'income' LIMIT 1", [$a['id']]) === false) {
                    $items[] = $this->appointmentItem($a, 'voucher:' . $a['id'], $remaining, 'voucher', (string) $a['starts_at']);
                }
            }
        }
        // 4) Kifizetett bérlet / utalvány bizonylat nélkül.
        foreach ($this->db->fetchAllAssociative(
            "SELECT p.*, t.name AS type_name, t.price_huf, t.kind AS type_kind, c.name AS customer_name FROM customer_passes p
             LEFT JOIN pass_types t ON t.id = p.pass_type_id LEFT JOIN customers c ON c.id = p.customer_id
             WHERE p.business_id = ? AND p.payment_status = 'paid' AND p.billingo_invoice_number IS NULL AND p.billingo_document_id IS NULL AND p.created_at >= ?",
            [$id, $sinceDate],
        ) as $p) {
            $type = $p['type_name'] === null ? null : ['kind' => $p['type_kind']];
            $price = (int) ($p['price_huf'] ?? 0);
            if ($price > 0 && !InvoicingService::passInvoicedOnRedemption($business, $type)) {
                $items[] = [
                    'key' => 'pass:' . $p['id'], 'type' => 'pass', 'date' => self::iso($p['created_at'] ?? $this->stamp()), 'customer' => $p['customer_name'] ?? $p['purchaser_email'],
                    'description' => ($p['type_name'] ?? '') . ' (' . $p['code'] . ')', 'amount_huf' => $price,
                    'payment_method' => ($p['payment_method'] ?? '') !== '' ? $p['payment_method'] : ($p['source'] === 'desk' ? 'cash' : 'online'), 'appointment_id' => null,
                ];
            }
        }
        // 5) Termékeladás vevővel, bizonylat nélkül (vevő nélkül nem is kérünk).
        foreach ($this->db->fetchAllAssociative(
            'SELECT s.*, pr.name AS product_name, c.name AS customer_name FROM product_sales s LEFT JOIN products pr ON pr.id = s.product_id LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.business_id = ? AND s.customer_id IS NOT NULL AND s.billingo_invoice_number IS NULL AND s.billingo_document_id IS NULL AND s.total_huf > 0 AND s.sold_at >= ?',
            [$id, $sinceDate],
        ) as $s) {
            $items[] = [
                'key' => 'sale:' . $s['id'], 'type' => 'sale', 'date' => self::iso($s['sold_at']), 'customer' => $s['customer_name'],
                'description' => ($s['product_name'] ?? '') . ((int) $s['quantity'] > 1 ? ' × ' . $s['quantity'] : ''), 'amount_huf' => (int) $s['total_huf'],
                'payment_method' => ($s['payment_method'] ?? '') !== '' ? $s['payment_method'] : 'cash', 'appointment_id' => null,
            ];
        }
        usort($items, static fn (array $a, array $b) => strcmp((string) $b['date'], (string) $a['date']));

        return $items;
    }

    /**
     * Egy hiányzó bizonylat újrapróbálása – szinkron, hogy a vállalkozó azonnal lássa az eredményt.
     *
     * @return array{number: ?string}
     */
    public function retry(int $businessId, string $key): array
    {
        $this->access->owned($businessId);
        $business = $this->invoicing->business($businessId) ?? [];
        $item = null;
        foreach ($this->missingFor($business) as $candidate) {
            if ($candidate['key'] === $key) {
                $item = $candidate;
                break;
            }
        }
        if ($item === null) {
            throw ApiException::field('missing', 'Ez a tétel már nem hiányzik (időközben elkészülhetett a bizonylata).');
        }
        [$type, $id] = explode(':', $key, 2) + ['', '0'];
        $id = (int) $id;
        try {
            $number = match ($type) {
                'online', 'voucher' => $this->invoicing->issueForAppointment($id, (int) $item['amount_huf'], (string) $item['payment_method'], null, null)['number'] ?? null,
                'payment' => $this->invoicing->issueForAppointment(
                    (int) ($this->db->fetchOne('SELECT appointment_id FROM payments WHERE id = ?', [$id]) ?: throw ApiException::notFound()),
                    (int) $item['amount_huf'],
                    (string) $item['payment_method'],
                    $id,
                    null,
                )['number'] ?? null,
                'pass' => $this->invoicing->issueForPass($id, (int) $item['amount_huf'], (string) $item['payment_method'])['number'] ?? null,
                default => $this->invoicing->issueForSale($id, (int) $item['amount_huf'], (string) $item['payment_method'])['number'] ?? null,
            };
        } catch (InvoiceProviderException $e) {
            throw new ApiException(502, 'A bizonylat kiállítása most sem sikerült: ' . $e->getMessage());
        }

        return ['number' => $number === '' ? null : $number];
    }

    // ─── Sztornó / PDF / NAV ─────────────────────────────────────

    /** @return array{cancelled: bool, cancel_number: ?string} */
    public function cancel(int $businessId, string $type, int $id, ?string $reasonInput): array
    {
        $this->access->owned($businessId);
        $reason = $reasonInput === null || trim($reasonInput) === '' ? 'kézi sztornó' : trim($reasonInput);
        try {
            switch ($type) {
                case 'appointment':
                    $this->invoicing->cancelAppointmentInvoice($this->findAppointmentInvoice($businessId, $id), $reason);

                    return ['cancelled' => true, 'cancel_number' => $this->repo->findAppointmentInvoice($id)['cancel_number'] ?? null];
                case 'standalone':
                    $this->invoicing->cancelStandalone($this->findStandalone($businessId, $id), $reason);

                    return ['cancelled' => true, 'cancel_number' => $this->repo->findStandalone($businessId, $id)['cancel_number'] ?? null];
                case 'pass':
                    $this->invoicing->cancelPassDocument($this->findItem('customer_passes', $businessId, $id), $reason);

                    return ['cancelled' => true, 'cancel_number' => $this->findItem('customer_passes', $businessId, $id)['invoice_cancel_number']];
                case 'sale':
                    $this->invoicing->cancelSaleDocument($this->findItem('product_sales', $businessId, $id), $reason);

                    return ['cancelled' => true, 'cancel_number' => $this->findItem('product_sales', $businessId, $id)['invoice_cancel_number']];
            }
        } catch (InvoiceProviderException $e) {
            throw new ApiException(502, 'A sztornó nem sikerült: ' . $e->getMessage());
        }

        throw ApiException::notFound();
    }

    /**
     * A bizonylat letöltése: link (Billingo) vagy a PDF tartalma (Számlázz.hu).
     *
     * @return array{url: ?string, content: ?string, file_name: string}
     */
    public function pdf(int $businessId, string $type, int $id): array
    {
        $this->access->owned($businessId);
        $business = $this->invoicing->business($businessId) ?? throw ApiException::notFound();
        [$provider, $kind, $externalId, $number] = $this->resolve($business, $type, $id);
        try {
            return $this->invoicing->documentFile($business, $provider, $kind, $externalId, $number);
        } catch (InvoiceProviderException $e) {
            throw new ApiException(502, 'A bizonylat nem tölthető le: ' . $e->getMessage());
        }
    }

    /** A foglalás adatlapjáról: a PDF csak akkor jön, ha a bizonylat valóban ehhez a foglaláshoz tartozik. @return array{url: ?string, content: ?string, file_name: string} */
    public function appointmentInvoicePdf(int $businessId, int $appointmentId, int $invoiceId): array
    {
        $invoice = $this->findAppointmentInvoice($businessId, $invoiceId);
        if ((int) $invoice['appointment_id'] !== $appointmentId) {
            throw ApiException::notFound('Nem található.');
        }

        return $this->pdf($businessId, 'appointment', $invoiceId);
    }

    /**
     * A bizonylat NAV (Online Számla) beküldési állapota. Csak a Billingo ad lekérdezhető állapotot.
     *
     * @return array<string, mixed>
     */
    public function navStatus(int $businessId, string $type, int $id): array
    {
        $this->access->owned($businessId);
        $business = $this->invoicing->business($businessId) ?? throw ApiException::notFound();
        [$provider, $kind, $externalId] = $this->resolve($business, $type, $id);
        if ($kind === 'receipt' && ($provider ?? 'billingo') === 'billingo') {
            return NavStatusDescriber::unsupported('A nyugták beküldése a NAV felé külön (eReceipt) folyamat – itt nincs lekérdezhető állapot.');
        }
        try {
            $nav = $this->invoicing->navStatus($business, $provider, $externalId);
        } catch (InvoiceProviderException $e) {
            throw new ApiException(502, 'A NAV-állapot nem kérdezhető le: ' . $e->getMessage());
        }

        return $nav === null ? NavStatusDescriber::unsupported('A Számlázz.hu a NAV-beküldés állapotát a saját felületén mutatja.') : NavStatusDescriber::present($nav);
    }

    // ─── Segédek ─────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $business
     *
     * @return array{0: ?string, 1: string, 2: ?int, 3: ?string} szolgáltató, fajta, külső azonosító, sorszám
     */
    private function resolve(array $business, string $type, int $id): array
    {
        $businessId = (int) $business['id'];
        if ($type === 'appointment') {
            $i = $this->findAppointmentInvoice($businessId, $id);

            return [$i['provider'], (string) $i['kind'], $i['external_id'] === null ? null : (int) $i['external_id'], $i['number']];
        }
        if ($type === 'standalone') {
            $i = $this->findStandalone($businessId, $id);

            return [$i['provider'], (string) ($i['kind'] ?? 'invoice'), ctype_digit((string) $i['external_id']) ? (int) $i['external_id'] : null, $i['number']];
        }
        if ($type === 'pass' || $type === 'sale') {
            $row = $this->findItem($type === 'pass' ? 'customer_passes' : 'product_sales', $businessId, $id);
            [$provider, $kind] = self::itemDocumentType($business, $row['invoice_provider'], $row['invoice_kind']);

            return [$provider, $kind, $row['billingo_document_id'] === null ? null : (int) $row['billingo_document_id'], $row['billingo_invoice_number']];
        }

        throw ApiException::notFound();
    }

    /**
     * Bérlet / termékeladás bizonylatának szolgáltatója és típusa – a régi sorokban a vállalkozás mostani beállítása.
     *
     * @param array<string, mixed> $business
     *
     * @return array{0: string, 1: string}
     */
    private static function itemDocumentType(array $business, ?string $provider, ?string $kind): array
    {
        return [
            $provider ?? (($business['invoice_provider'] ?? '') !== '' ? (string) $business['invoice_provider'] : 'billingo'),
            $kind ?? (($business['document_type'] ?? '') === 'receipt' ? 'receipt' : 'invoice'),
        ];
    }

    /** @return array<string, mixed> */
    private function findAppointmentInvoice(int $businessId, int $id): array
    {
        $invoice = $this->repo->findAppointmentInvoice($id);
        $owner = $invoice === null ? false : $this->db->fetchOne('SELECT business_id FROM appointments WHERE id = ?', [$invoice['appointment_id']]);
        if ($invoice === null || (int) $owner !== $businessId) {
            throw ApiException::notFound(sprintf('No query results for model [App\\Models\\AppointmentInvoice] %d', $id));
        }

        return $invoice;
    }

    /** @return array<string, mixed> */
    private function findStandalone(int $businessId, int $id): array
    {
        return $this->repo->findStandalone($businessId, $id) ?? throw ApiException::notFound(sprintf('No query results for model [App\\Models\\StandaloneInvoice] %d', $id));
    }

    /** @return array<string, mixed> */
    private function findItem(string $table, int $businessId, int $id): array
    {
        $row = $this->db->fetchAssociative("SELECT * FROM {$table} WHERE id = ? AND business_id = ?", [$id, $businessId]);

        return $row !== false ? $row : throw ApiException::notFound();
    }

    /**
     * Pénztári foglalás-fizetés bizonylatolandó összege (utalványos résszel, ha az még nincs számlázva).
     *
     * @param array<string, mixed> $payment
     * @param array<string, mixed> $appointment
     */
    private function paymentInvoiceAmount(array $payment, array $appointment): int
    {
        $invoiced = $this->repo->activeSum((int) $appointment['id']);
        $voucherPart = 0;
        if ($invoiced === 0 && $this->invoicing->isVoucherInvoicedOnRedemption($appointment)) {
            $voucherPart = max(0, (int) ($appointment['total_price_huf'] ?? 0) - (int) ($appointment['addons_price_huf'] ?? 0));
        }

        return min((int) $payment['amount_huf'] + $voucherPart, $this->invoicing->remainingInvoiceableAmount($appointment));
    }

    /**
     * @param array<string, mixed> $a
     *
     * @return array<string, mixed>
     */
    private function appointmentItem(array $a, string $key, int $amount, string $method, string $date): array
    {
        $customer = $a['customer_id'] === null ? null : $this->db->fetchOne('SELECT name FROM customers WHERE id = ?', [$a['customer_id']]);
        $service = $a['service_id'] === null ? null : $this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$a['service_id']]);

        return [
            'key' => $key, 'type' => 'appointment', 'date' => self::iso($date), 'customer' => $customer === false ? null : $customer,
            'description' => ($service === false ? '' : $service) . ' (' . (new \DateTimeImmutable($a['starts_at']))->format('Y.m.d. H:i') . ')',
            'amount_huf' => $amount, 'payment_method' => $method, 'appointment_id' => (int) $a['id'],
        ];
    }

    private static function iso(mixed $value): string
    {
        return (new \DateTimeImmutable((string) $value))->format('Y-m-d\TH:i:s');
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }

    private function local(mixed $value): ?string
    {
        return $value === null ? null : ApiDates::local(new \DateTimeImmutable((string) $value));
    }
}
