<?php

declare(strict_types=1);

namespace App\Invoicing;

use App\Business\BusinessAccess;
use App\Http\ApiDates;
use App\Http\ApiException;
use Doctrine\DBAL\Connection;

/**
 * Az automatikusan kiállított bizonylatok listája és a kiállított bizonylatok kezelése (sztornó, PDF, NAV-állapot). A bizonylatot a
 * típusa (appointment | standalone) és az azonosítója adja meg – mindig ennek a vállalkozásnak a bizonylatai közül. A bérlet- és
 * termékeladás-bizonylat, a hiányzó bizonylatok és az újrapróbálás a következő körben jön.
 */
final class DocumentService
{
    private const LIMIT = 100;

    public function __construct(
        private readonly BusinessAccess $access,
        private readonly InvoicingService $invoicing,
        private readonly InvoicingRepository $repo,
        private readonly Connection $db,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function auto(int $businessId): array
    {
        $this->access->owned($businessId);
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
        usort($rows, static fn (array $a, array $b) => strcmp((string) $b['date'], (string) $a['date']));

        return array_slice($rows, 0, self::LIMIT);
    }

    /** @return array{cancelled: bool, cancel_number: ?string} */
    public function cancel(int $businessId, string $type, int $id, ?string $reasonInput): array
    {
        $this->access->owned($businessId);
        $reason = $reasonInput === null || trim($reasonInput) === '' ? 'kézi sztornó' : trim($reasonInput);
        try {
            if ($type === 'appointment') {
                $invoice = $this->findAppointmentInvoice($businessId, $id);
                $this->invoicing->cancelAppointmentInvoice($invoice, $reason);

                return ['cancelled' => true, 'cancel_number' => $this->repo->findAppointmentInvoice($id)['cancel_number'] ?? null];
            }
            if ($type === 'standalone') {
                $invoice = $this->findStandalone($businessId, $id);
                $this->invoicing->cancelStandalone($invoice, $reason);

                return ['cancelled' => true, 'cancel_number' => $this->repo->findStandalone($businessId, $id)['cancel_number'] ?? null];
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
        [$provider, $kind, $externalId, $number] = $this->resolve($businessId, $type, $id);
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
        [$provider, $kind, $externalId] = $this->resolve($businessId, $type, $id);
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

    /** @return array{0: ?string, 1: string, 2: ?int, 3: ?string} szolgáltató, fajta, külső azonosító, sorszám */
    private function resolve(int $businessId, string $type, int $id): array
    {
        if ($type === 'appointment') {
            $i = $this->findAppointmentInvoice($businessId, $id);

            return [$i['provider'], (string) $i['kind'], $i['external_id'] === null ? null : (int) $i['external_id'], $i['number']];
        }
        if ($type === 'standalone') {
            $i = $this->findStandalone($businessId, $id);

            return [$i['provider'], (string) ($i['kind'] ?? 'invoice'), ctype_digit((string) $i['external_id']) ? (int) $i['external_id'] : null, $i['number']];
        }

        throw ApiException::notFound();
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

    private function local(mixed $value): ?string
    {
        return $value === null ? null : ApiDates::local(new \DateTimeImmutable((string) $value));
    }
}
