<?php

declare(strict_types=1);

namespace App\Invoicing;

use App\Booking\AppointmentStatusChanged;
use App\Register\CashRegister;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Többcélú utalvánnyal fedezett, megtartott foglalás: ha a helyszínen nincs mit fizetni (nincs kiegészítő, vagy már rendezve), itt
 * megy ki a számla „Utalvány” fizetési móddal. Ha van még pénztári hátralék, a Pénztárban rögzített fizetés viszi rá az utalványos
 * részt is. A tömeges lezáráskor ({@see invoicePending()}) az ütemező hívja.
 */
final class VoucherInvoiceOnComplete implements EventSubscriberInterface
{
    public function __construct(
        private readonly InvoicingService $invoicing,
        private readonly CashRegister $register,
        private readonly InvoiceJobs $jobs,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [AppointmentStatusChanged::class => 'onStatusChanged'];
    }

    public function onStatusChanged(AppointmentStatusChanged $event): void
    {
        if ($event->newStatus !== 'completed') {
            return;
        }
        $appointment = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ?', [$event->appointmentId]);
        if ($appointment !== false) {
            $this->handle($appointment);
        }
    }

    /** A tömeges lezárás nem süt el eseményt: az elmúlt két hét megtartott, utalvánnyal fedezett foglalásait itt pótoljuk. Az érintett foglalások száma. */
    public function invoicePending(): int
    {
        $since = $this->clock->now()->modify('-14 days')->format('Y-m-d 00:00:00');
        $count = 0;
        foreach ($this->db->fetchAllAssociative(
            "SELECT a.* FROM appointments a JOIN businesses b ON b.id = a.business_id
             WHERE a.status = 'completed' AND a.customer_pass_id IS NOT NULL AND a.starts_at >= ? AND b.voucher_vat_mode = 'on_redemption' AND b.billingo_enabled = 1
               AND NOT EXISTS (SELECT 1 FROM appointment_invoices i WHERE i.appointment_id = a.id AND i.cancelled_at IS NULL)",
            [$since],
        ) as $appointment) {
            $count += $this->handle($appointment) ? 1 : 0;
        }

        return $count;
    }

    /** @param array<string, mixed> $appointment */
    private function handle(array $appointment): bool
    {
        if (!$this->invoicing->isVoucherInvoicedOnRedemption($appointment)) {
            return false;
        }
        $business = $this->invoicing->business((int) $appointment['business_id']);
        $remaining = $this->invoicing->remainingInvoiceableAmount($appointment);
        if ($business === null || !$this->invoicing->isAuto($business) || $remaining <= 0 || $this->register->amountDue($appointment) > 0) {
            return false;
        }
        $this->jobs->createAppointmentInvoice((int) $appointment['id'], $remaining, 'voucher', null);

        return true;
    }
}
