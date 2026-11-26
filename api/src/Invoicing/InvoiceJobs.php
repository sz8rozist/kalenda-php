<?php

declare(strict_types=1);

namespace App\Invoicing;

use App\Business\BusinessNotifications;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Az automatikus bizonylatolás belépési pontjai (a Laravel CreateInvoice / CreatePassInvoice jobjai): külső API-t hívnak, ezért
 * a hiba sosem akaszthatja meg a kiváltó műveletet (fizetés, eladás) – a vállalkozó értesítést kap, és a Számlák oldal „Hiányzó
 * bizonylatok” fülén újrapróbálhatja.
 */
final class InvoiceJobs
{
    public function __construct(
        private readonly InvoicingService $invoicing,
        private readonly BusinessNotifications $notifications,
        private readonly Connection $db,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Bizonylat egy foglaláshoz.
     *
     * @param ?int $amountHuf null = a foglaláskor online kifizetett előleg / teljes összeg (Stripe); megadva = helyszínen (Pénztárban)
     *                        átvett összeg vagy utalvány-beváltás
     * @param ?int $paymentId a pénztári tétel, amiről a bizonylat szól (sztornóhoz, idempotenciához)
     */
    public function createAppointmentInvoice(int $appointmentId, ?int $amountHuf, string $paymentMethod, ?int $paymentId): void
    {
        $appointment = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ?', [$appointmentId]);
        if ($appointment === false) {
            return;
        }
        try {
            // Kézi bizonylatolási módban nem készül automatikus bizonylat: a tulajdonos állítja ki a foglalásról.
            $business = $this->invoicing->business((int) $appointment['business_id']);
            if ($business === null || !$this->invoicing->isAuto($business)) {
                return;
            }
            if ($amountHuf === null) {
                if ($appointment['payment_status'] !== 'paid') {
                    return;
                }
                // Az online fizetésről már van érvényes bizonylat → dupla indítás.
                if ($this->db->fetchOne("SELECT 1 FROM appointment_invoices WHERE appointment_id = ? AND cancelled_at IS NULL AND (payment_method = 'online' OR payment_method IS NULL) LIMIT 1", [$appointmentId]) !== false) {
                    return;
                }
            }
            $amount = $amountHuf ?? (int) ($appointment['payment_amount_huf'] ?? 0);
            $this->invoicing->issueForAppointment($appointmentId, $amount, $paymentMethod, $paymentId);
        } catch (\Throwable $e) {
            $customer = $appointment['customer_id'] === null ? null : $this->db->fetchOne('SELECT name FROM customers WHERE id = ?', [$appointment['customer_id']]);
            $this->failed((int) $appointment['business_id'], 'Nem sikerült kiállítani a bizonylatot (' . ($customer ?: '') . ', ' . (new \DateTimeImmutable($appointment['starts_at']))->format('Y.m.d. H:i') . '): ' . self::trim($e), $e);
        }
    }

    /** Automatikus számla / nyugta egy kifizetett bérlet / utalvány-vásárláshoz. */
    public function createPassInvoice(int $passId, string $paymentMethod): void
    {
        $pass = $this->db->fetchAssociative('SELECT * FROM customer_passes WHERE id = ?', [$passId]);
        if ($pass === false || $pass['payment_status'] !== 'paid') {
            return;
        }
        try {
            $business = $this->invoicing->business((int) $pass['business_id']);
            if ($business === null || !$this->invoicing->isAuto($business)) {
                return;
            }
            $type = $this->db->fetchAssociative('SELECT price_huf FROM pass_types WHERE id = ?', [$pass['pass_type_id']]);
            $this->invoicing->issueForPass($passId, (int) ($type['price_huf'] ?? 0), $paymentMethod);
        } catch (\Throwable $e) {
            $name = $this->db->fetchOne('SELECT name FROM pass_types WHERE id = ?', [$pass['pass_type_id']]);
            $this->failed((int) $pass['business_id'], 'Nem sikerült kiállítani a bizonylatot (' . ($name ?: '') . ', ' . $pass['code'] . '): ' . self::trim($e), $e);
        }
    }

    private function failed(int $businessId, string $message, \Throwable $e): void
    {
        $this->logger->error($message, ['exception' => $e]);
        $this->notifications->notify($businessId, 'invoice_failed', $message, '/business/' . $businessId . '/invoices?tab=missing');
    }

    /** mb_strimwidth($message, 0, 150, '…'). */
    private static function trim(\Throwable $e): string
    {
        $message = $e->getMessage();

        return mb_strlen($message) <= 150 ? $message : mb_substr($message, 0, 149) . '…';
    }
}
