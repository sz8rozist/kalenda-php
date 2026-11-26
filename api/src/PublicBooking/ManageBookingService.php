<?php

declare(strict_types=1);

namespace App\PublicBooking;

use App\Booking\AppointmentBooking;
use App\Booking\AppointmentMails;
use App\Booking\AppointmentPolicy;
use App\Booking\AppointmentRepository;
use App\Booking\Availability;
use App\Dto\Request\PublicRescheduleRequest;
use App\Http\ApiException;
use App\Offering\ServiceRepository;
use App\Payments\PaymentConfirmation;
use App\Payments\StripePayments;
use App\Repository\BusinessRepository;
use App\Staff\StaffRepository;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Az ügyfél saját foglalása, jelszó nélkül – a kitalálhatatlan tokennel: a manage_token a megtekintés, módosítás és lemondás;
 * a cancel_token a levelekben lévő "csak lemondani szeretném" link.
 */
final class ManageBookingService
{
    public function __construct(
        private readonly Connection $db,
        private readonly AppointmentRepository $appointments,
        private readonly BusinessRepository $businesses,
        private readonly ServiceRepository $services,
        private readonly StaffRepository $staff,
        private readonly PublicBookingService $booking,
        private readonly AppointmentBooking $appointmentBooking,
        private readonly AppointmentMails $mails,
        private readonly Availability $availability,
        private readonly PublicAppointmentMapper $mapper,
        private readonly ClockInterface $clock,
        private readonly PaymentConfirmation $paymentConfirmation,
        private readonly StripePayments $stripePayments,
    ) {
    }

    /**
     * Visszatérés a Stripe Checkoutból. A session_id-t a szerver ellenőrzi – a böngésző által küldött érték önmagában nem igazol semmit.
     *
     * @return array{appointment: array<string, mixed>, paid: bool}
     */
    public function confirmPayment(string $manageToken, string $sessionId): array
    {
        $appointment = $this->byToken('manage_token', $manageToken);
        $paid = $this->paymentConfirmation->confirmCheckout($appointment, $sessionId);
        $reloaded = $this->appointments->findById((int) $appointment['id']) ?? $appointment;

        return ['appointment' => $this->mapper->map($reloaded), 'paid' => $paid];
    }

    /**
     * „Fizetés most”: új Stripe Checkout a még ki nem fizetett előleghez (pl. ha a vendég megszakította az első fizetést).
     *
     * @return array{checkout_url: string}
     */
    public function startCheckout(string $manageToken, ?string $embedHost): array
    {
        $appointment = $this->byToken('manage_token', $manageToken);
        $amount = (int) ($appointment['payment_amount_huf'] ?? 0);
        if ($appointment['payment_status'] !== 'pending' || $amount <= 0 || in_array($appointment['status'], ['cancelled', 'no_show'], true)) {
            throw ApiException::field('payment', 'Ehhez a foglaláshoz nincs fizetendő előleg.');
        }
        $session = $this->stripePayments->createAppointmentCheckout($appointment, $amount, $embedHost);
        if (($session['url'] ?? '') === '') {
            throw new ApiException(502, $session['error'] ?? 'Nem sikerült elindítani a fizetést.');
        }
        $this->appointments->update((int) $appointment['id'], ['stripe_checkout_session_id' => $session['session_id']], $this->clock->now()->format('Y-m-d H:i:s'));

        return ['checkout_url' => (string) $session['url']];
    }

    /** @return array<string, mixed> */
    public function show(string $manageToken): array
    {
        return $this->mapper->map($this->byToken('manage_token', $manageToken));
    }

    /**
     * Szabad időpontok áthelyezéshez – a foglalás saját szolgáltatására és munkatársára.
     *
     * @return list<string>
     */
    public function slots(string $manageToken, \DateTimeImmutable $date): array
    {
        $appointment = $this->byToken('manage_token', $manageToken);
        $service = $this->services->find((int) $appointment['business_id'], (int) $appointment['service_id']);
        $staff = $this->staff->find((int) $appointment['business_id'], (int) $appointment['staff_id']);
        if ($service === null || $staff === null) {
            throw ApiException::notFound();
        }

        return $this->availability->availableSlots($staff, $service, $date, $this->appointmentBooking->addonMinutes((int) $appointment['id']));
    }

    /** @return array<string, mixed> */
    public function reschedule(string $manageToken, PublicRescheduleRequest $request): array
    {
        $appointment = $this->byToken('manage_token', $manageToken);
        if ($request->date !== null && $request->date->format('Y-m-d') < $this->clock->now()->format('Y-m-d')) {
            throw ApiException::field('date', 'A dátum nem lehet múltbeli.');
        }
        $business = $this->businesses->find((int) $appointment['business_id']);
        if (!AppointmentPolicy::canBeModified($appointment, $business, $this->clock->now())) {
            throw ApiException::field('appointment', 'Ez a foglalás már nem módosítható.');
        }
        $this->booking->reschedule($appointment, new \DateTimeImmutable((string) $request->date?->format('Y-m-d')), (string) $request->time, $request->notes);

        return $this->mapper->map($this->appointments->findById((int) $appointment['id']) ?? $appointment);
    }

    /** @return array<string, mixed> */
    public function cancelByManageToken(string $manageToken): array
    {
        return $this->cancel($this->byToken('manage_token', $manageToken));
    }

    // ─── Lemondó link (cancel_token) ─────────────────────────

    /** @return array<string, mixed> */
    public function showByCancelToken(string $cancelToken): array
    {
        return $this->mapper->map($this->byToken('cancel_token', $cancelToken));
    }

    /** @return array<string, mixed> */
    public function cancelByCancelToken(string $cancelToken): array
    {
        return $this->cancel($this->byToken('cancel_token', $cancelToken));
    }

    /**
     * Az online fizetés visszatérítése az 5. fázisban jön (addig a lemondás a pénzt nem érinti).
     *
     * @param array<string, mixed> $appointment
     *
     * @return array<string, mixed>
     */
    private function cancel(array $appointment): array
    {
        $business = $this->businesses->find((int) $appointment['business_id']);
        if (!AppointmentPolicy::canBeCancelled($appointment, $business, $this->clock->now())) {
            throw ApiException::field('appointment', 'Ez a foglalás már nem mondható le.');
        }

        // Visszatérítés csak akkor jár, ha ki lett fizetve ÉS a lemondás a határidőn kívül történik – ezt az ügyfél előre látja
        // (policy.eligible_for_refund).
        $eligible = $appointment['payment_status'] === 'paid'
            && intdiv((new \DateTimeImmutable($appointment['starts_at']))->getTimestamp() - $this->clock->now()->getTimestamp(), 3600) >= ($business?->getRefundCutoffHours() ?? 24);

        // A státuszváltás eseményt küld a többi modulnak, és az ügyfél lemondó levelet kap.
        $this->appointmentBooking->changeStatus($appointment, 'cancelled', $eligible);
        $updated = $this->appointments->findById((int) $appointment['id']) ?? $appointment;
        $this->mails->notifyCancelledByCustomer($updated);

        return $this->mapper->map($updated);
    }

    /** @return array<string, mixed> */
    private function byToken(string $column, string $token): array
    {
        $row = $token === '' ? false : $this->db->fetchAssociative("SELECT * FROM appointments WHERE {$column} = ?", [$token]);

        return $row !== false ? $row : throw ApiException::notFound('No query results for model [App\\Models\\Appointment]');
    }
}
