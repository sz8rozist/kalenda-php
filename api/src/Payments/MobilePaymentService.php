<?php

declare(strict_types=1);

namespace App\Payments;

use App\Booking\AppointmentRepository;
use App\Http\ApiException;
use App\PublicBooking\PublicAppointmentMapper;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Foglalási előleg fizetése a mobilalkalmazásban (Stripe PaymentSheet, Apple Pay / Google Pay), a Checkout-átirányítás helyett. A
 * foglalás-kezelő token azonosítja a foglalást; a kifizetést a webhook (`payment_intent.succeeded`) vagy az app visszaigazolása
 * rögzíti ugyanazon az idempotens ponton ({@see PaymentConfirmation}).
 */
final class MobilePaymentService
{
    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly StripePayments $stripePayments,
        private readonly PaymentConfirmation $confirmation,
        private readonly PublicAppointmentMapper $mapper,
        #[Autowire('%app.stripe_publishable_key%')] private readonly ?string $publishableKey,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * PaymentIntent a még ki nem fizetett előleghez; a titkot csak a foglalás-kezelő token birtokosa kapja.
     *
     * @return array<string, mixed>
     */
    public function paymentSheet(string $manageToken): array
    {
        $appointment = $this->byManageToken($manageToken);
        $amount = (int) ($appointment['payment_amount_huf'] ?? 0);
        if ($appointment['payment_status'] !== 'pending' || $amount <= 0) {
            throw ApiException::field('payment', 'Ehhez a foglaláshoz nincs fizetendő előleg.');
        }
        if ($this->publishableKey === null || trim($this->publishableKey) === '') {
            throw new ApiException(502, 'A mobil fizetés nincs beállítva (STRIPE_PUBLISHABLE_KEY hiányzik).');
        }
        $intent = $this->stripePayments->createAppointmentPaymentIntent($appointment, $amount);
        if ($intent['client_secret'] === null) {
            throw new ApiException(502, $intent['error'] ?? 'Nem sikerült elindítani a fizetést.');
        }
        // Az ellenőrzéshez megjegyezzük, melyik PaymentIntent tartozik ehhez a foglaláshoz.
        $this->appointments->update((int) $appointment['id'], ['stripe_payment_intent_id' => $intent['intent_id']], $this->clock->now()->format('Y-m-d H:i:s'));

        return [
            'client_secret' => $intent['client_secret'], 'payment_intent_id' => $intent['intent_id'], 'publishable_key' => trim($this->publishableKey),
            'stripe_account_id' => $intent['account_id'], 'amount_huf' => $amount, 'currency' => 'huf',
        ];
    }

    /**
     * Az app visszaigazolása a sikeres PaymentSheet után. Csak UX-gyorsítás – a hiteles forrás a webhook. Az app által küldött
     * azonosítóban nem bízunk: csak az ehhez a foglaláshoz létrehozott PaymentIntent fogadható el, amelynek a Stripe-nál is
     * „succeeded” az állapota, és a metaadata erre a foglalásra mutat.
     *
     * @return array{appointment: array<string, mixed>, paid: bool}
     */
    public function confirm(string $manageToken, string $paymentIntentId): array
    {
        $appointment = $this->byManageToken($manageToken);
        $paid = $appointment['payment_status'] === 'paid';
        if (!$paid && ($appointment['stripe_payment_intent_id'] ?? '') !== '' && hash_equals((string) $appointment['stripe_payment_intent_id'], $paymentIntentId)) {
            $intent = $this->stripePayments->retrievePaymentIntent($paymentIntentId, (int) $appointment['business_id']);
            if ($intent !== null && PaymentConfirmation::text($intent['status'] ?? null) === 'succeeded'
                && (string) $appointment['id'] === PaymentConfirmation::text($intent['metadata']['appointment_id'] ?? null)) {
                $this->confirmation->markAppointmentPaidByIntent((int) $appointment['id'], $paymentIntentId);
                $paid = true;
            }
        }
        $reloaded = $this->appointments->findById((int) $appointment['id']) ?? $appointment;

        return ['appointment' => $this->mapper->map($reloaded), 'paid' => $paid];
    }

    /** @return array<string, mixed> */
    private function byManageToken(string $token): array
    {
        $row = $token === '' ? false : $this->db->fetchAssociative('SELECT * FROM appointments WHERE manage_token = ?', [$token]);

        return $row !== false ? $row : throw ApiException::notFound('No query results for model [App\\Models\\Appointment]');
    }
}
