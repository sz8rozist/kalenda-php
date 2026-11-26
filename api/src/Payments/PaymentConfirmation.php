<?php

declare(strict_types=1);

namespace App\Payments;

use App\Booking\AppointmentMails;
use App\Booking\AppointmentRepository;
use App\Invoicing\InvoicingService;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Psr\Clock\ClockInterface;

/**
 * Online fizetések megerősítése – a közös, idempotens „kifizetve” pont: a Stripe webhook és a Checkoutból való visszatérés is
 * ezt hívja, így a foglalás pontosan egyszer, ugyanazzal a logikával kerül megerősítésre, bárhonnan jön előbb a jelzés.
 * Átmeneti: az automatikus számla a számlázás fázisában (5e) kapcsolódik be.
 */
final class PaymentConfirmation
{
    public function __construct(
        private readonly Connection $db,
        private readonly AppointmentRepository $appointments,
        private readonly StripePayments $stripePayments,
        private readonly AppointmentMails $mails,
        private readonly ClockInterface $clock,
        private readonly InvoicingService $invoicing,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Foglalási előleg kifizetve → visszaigazoló e-mail (egyszer). @param array<string, mixed> $session */
    public function markAppointmentPaid(int $appointmentId, array $session): void
    {
        $this->markPaid($appointmentId, self::text($session['payment_intent'] ?? null), self::text($session['id'] ?? null));
    }

    /**
     * Visszatérés a Stripe Checkoutból (success_url). Csak UX-gyorsítás – a hiteles forrás a webhook. A böngészőből jövő
     * session_id-ben nem bízunk: csak az a munkamenet fogadható el, amit ehhez a foglaláshoz indítottunk, és amelynek a
     * metaadata is erre a foglalásra mutat. Igaz, ha a foglalás ki van fizetve.
     *
     * @param array<string, mixed> $appointment
     */
    public function confirmCheckout(array $appointment, string $sessionId): bool
    {
        if ($appointment['payment_status'] === 'paid') {
            return true;
        }
        $known = (string) ($appointment['stripe_checkout_session_id'] ?? '');
        if ($known === '' || !hash_equals($known, $sessionId)) {
            return false;
        }
        $session = $this->stripePayments->retrieveCheckoutSession($sessionId, (int) $appointment['business_id']);
        if ($session === null || ($session['payment_status'] ?? null) !== 'paid' || (string) ($session['metadata']['appointment_id'] ?? '') !== (string) $appointment['id']) {
            return false;
        }
        $this->markAppointmentPaid((int) $appointment['id'], $session);

        return true;
    }

    private function markPaid(int $appointmentId, ?string $intent, ?string $sessionId): void
    {
        $transitioned = $this->db->transactional(function () use ($appointmentId, $intent, $sessionId): bool {
            $row = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ? FOR UPDATE', [$appointmentId]);
            if ($row === false || $row['payment_status'] === 'paid') {
                return false;
            }
            $stamp = $this->clock->now()->format('Y-m-d H:i:s');
            $this->appointments->update($appointmentId, [
                'payment_status' => 'paid', 'paid_at' => $stamp,
                'stripe_payment_intent_id' => $intent ?? $row['stripe_payment_intent_id'],
                'stripe_checkout_session_id' => $sessionId ?? $row['stripe_checkout_session_id'],
            ], $stamp);

            return true;
        });
        if ($transitioned) {
            // A tranzakció után: a levél hibája nem akasztja meg a megerősítést.
            $appointment = $this->appointments->findById($appointmentId);
            if ($appointment !== null) {
                $this->issueInvoice($appointment);
                $this->mails->sendConfirmation($appointment, true);
            }
        }
    }

    /** Automatikus bizonylat a befizetett előlegről (ha be van állítva); a hiba nem akasztja meg a megerősítést. @param array<string, mixed> $appointment */
    private function issueInvoice(array $appointment): void
    {
        try {
            $business = $this->invoicing->business((int) $appointment['business_id']);
            if ($business !== null && $this->invoicing->isAuto($business)) {
                $this->invoicing->issueForAppointment((int) $appointment['id'], (int) ($appointment['payment_amount_huf'] ?? 0), 'online', null);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Az automatikus bizonylat kiállítása sikertelen (foglalás {id}).', ['id' => $appointment['id'], 'exception' => $e]);
        }
    }

    public static function text(mixed $value): ?string
    {
        return $value === null || is_array($value) ? null : (string) $value;
    }
}
