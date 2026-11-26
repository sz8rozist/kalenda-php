<?php

declare(strict_types=1);

namespace App\Booking;

use App\Dto\Request\AppointmentCreateRequest;
use App\Http\ApiException;
use App\Activity\ActivityLogger;
use App\Business\BusinessNotifications;
use App\Invoicing\InvoicingService;
use App\Offering\Rentals;
use App\Offering\ServiceRepository;
use App\Payments\StripePayments;
use App\Staff\StaffRepository;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * A vállalkozó által kezelt foglalások: felvitel, státuszváltás, áthelyezés (a Laravel AppointmentService).
 * Az ügyfél-oldali foglalás a nyilvános foglalási modulé (3b).
 *
 * Átmeneti: az értesítő e-mailek (visszaigazolás, jóváhagyás, lemondás, áthelyezés) és az online fizetés visszatérítése a 3b / 5. fázisban
 * jön; a státuszváltás `AppointmentStatusChanged` eseményt küld, amire a többi modul (várólista, bérlet, hűség, készlet) iratkozik fel.
 */
final class AppointmentBooking
{
    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly ServiceRepository $services,
        private readonly StaffRepository $staff,
        private readonly Availability $availability,
        private readonly Connection $db,
        private readonly EventDispatcherInterface $events,
        private readonly ClockInterface $clock,
        private readonly AppointmentMails $mails,
        private readonly StripePayments $stripePayments,
        private readonly BusinessNotifications $notifications,
        private readonly InvoicingService $invoicing,
        private readonly LoggerInterface $logger,
        private readonly ActivityLogger $activity,
    ) {
    }

    /**
     * Foglalás felvitele a vállalkozói felületről – rögtön megerősített.
     *
     * @return array<string, mixed> a létrehozott foglalás sora
     */
    public function createByBusiness(int $businessId, AppointmentCreateRequest $request): array
    {
        $created = $this->db->transactional(function () use ($businessId, $request): array {
            ['service' => $service, 'staff' => $staff] = $this->resolveBookable($businessId, (int) $request->serviceId, (int) $request->staffId);
            $stamp = $this->stamp();
            $customer = $this->resolveCustomer($businessId, $request, $stamp);

            $date = new \DateTimeImmutable((string) $request->date?->format('Y-m-d'));
            $startsAt = $date->modify((string) $request->time);

            // Bérlésnél a vállalkozó is választ időtartamot (alapból a legkisebb); a foglalás ára az óradíjból jön.
            $minutes = Rentals::resolveMinutes($service, $request->durationMinutes);
            $extra = Rentals::extraMinutes($service, $minutes);

            // A munkatárs sorának zárolása: két egyidejű felvitel ne foglalhassa le ugyanazt az idősávot (az
            // ellenőrzés és a mentés közé ne csússzon be más).
            $this->appointments->lockStaff((int) $staff['id']);
            if (!in_array((string) $request->time, $this->availability->availableSlots($staff, $service, $date, $extra), true)) {
                throw ApiException::field('time', 'Ez az időpont már foglalt.');
            }

            $id = $this->appointments->insert($businessId, [
                'staff_id' => $staff['id'],
                'service_id' => $service['id'],
                'customer_id' => $customer['id'],
                'starts_at' => $startsAt->format('Y-m-d H:i:s'),
                'ends_at' => $startsAt->modify("+{$minutes} minutes")->format('Y-m-d H:i:s'),
                'status' => 'confirmed',
                'reschedulable' => (int) !$service['is_rental'],
                'notes' => $request->notes,
                // Az ár a foglalás pillanatképe – erre épül a bizonylatolás, a bevétel-riportok és a hűségpont is.
                'total_price_huf' => max(0, Rentals::price($service, $minutes)),
                'addons_price_huf' => 0,
            ], $stamp);

            return $this->appointments->findById($id) ?? [];
        });

        // Visszaigazoló levél a tranzakció után (egy sikertelen levél nem akasztja meg a foglalást).
        if ($request->sendEmail ?? true) {
            $this->mails->sendConfirmation($created, false);
        }

        return $created;
    }

    /**
     * Áthelyezés a vállalkozás oldaláról (munkatársi portál). A szolgáltatás és a munkatárs nem változik – csak az időpont, a foglalt
     * időtartam megtartásával. Az ügyfél értesítést kap a régi → új időpontról.
     *
     * @param array<string, mixed> $appointment
     *
     * @return bool történt-e tényleges változás
     */
    public function rescheduleByBusiness(array $appointment, \DateTimeImmutable $date, string $time): bool
    {
        if (!$appointment['reschedulable']) {
            throw ApiException::field('appointment', 'Ez a foglalás nem helyezhető át – mondd le, és vedd fel újra.');
        }
        if ($appointment['group_session_id'] !== null) {
            throw ApiException::field('appointment', 'Csoportos alkalom jelentkezése nem helyezhető át – mondd le, és vedd fel újra másik alkalomra.');
        }
        $old = new \DateTimeImmutable($appointment['starts_at']);
        if ($old->format('Y-m-d') === $date->format('Y-m-d') && $old->format('H:i') === $time) {
            return false;
        }

        $this->move($appointment, $date, $time, 'Ez az időpont már foglalt.');
        $this->mails->sendRescheduled($this->appointments->findById((int) $appointment['id']) ?? $appointment, $old);

        return true;
    }

    /**
     * Az időpont módosítása a szabad időpontok ellenőrzésével (a vállalkozói és az ügyfél-oldali áthelyezés közös lépése).
     *
     * @param array<string, mixed> $appointment
     */
    public function move(array $appointment, \DateTimeImmutable $date, string $time, string $unavailableMessage): void
    {
        $this->db->transactional(function () use ($appointment, $date, $time, $unavailableMessage): void {
            $service = $this->services->find((int) $appointment['business_id'], (int) $appointment['service_id']);
            $staff = $this->staff->find((int) $appointment['business_id'], (int) $appointment['staff_id']);
            if ($service === null || $staff === null) {
                throw ApiException::notFound();
            }
            $addonMinutes = $this->addonMinutes((int) $appointment['id']);
            $this->appointments->lockStaff((int) $staff['id']);
            if (!in_array($time, $this->availability->availableSlots($staff, $service, $date, $addonMinutes), true)) {
                throw ApiException::field('time', $unavailableMessage);
            }
            $startsAt = $date->modify($time);
            $this->appointments->update((int) $appointment['id'], [
                'starts_at' => $startsAt->format('Y-m-d H:i:s'),
                'ends_at' => $startsAt->modify('+' . ((int) $service['duration_minutes'] + $addonMinutes) . ' minutes')->format('Y-m-d H:i:s'),
            ], $this->stamp());
        });
    }

    /** Appointment::addonMinutes – a választott kiegészítők plusz ideje. */
    public function addonMinutes(int $appointmentId): int
    {
        return $this->appointments->sumAddonMinutes($appointmentId);
    }

    /**
     * Státuszváltás. A státusz-kezelők (várólista, bérlet, hűség, készlet…) az `AppointmentStatusChanged` eseményre iratkoznak fel.
     *
     * @param array<string, mixed> $appointment
     *
     * @return bool történt-e visszatérítés (lemondáskor, ha $refund és az online fizetés ki van fizetve)
     */
    public function changeStatus(array $appointment, string $status, bool $refund): bool
    {
        $old = (string) $appointment['status'];
        $values = ['status' => $status];
        $refunded = false;

        // Lemondáskor a kifizetett előleg visszajár (a vállalkozó fiókjáról, a platform jutalékával együtt).
        if ($status === 'cancelled' && $old !== 'cancelled' && $refund && $appointment['payment_status'] === 'paid') {
            $amount = $appointment['payment_amount_huf'] === null ? null : (int) $appointment['payment_amount_huf'];
            $refunded = $this->stripePayments->refundAppointmentPayment($appointment, $amount);
            if ($refunded) {
                $values += ['payment_status' => 'refunded', 'refunded_at' => $this->stamp(), 'refund_amount_huf' => $amount];
                // A visszatérített összegről szóló bizonylatok sztornója; a hiba nem akadályozza a lemondást.
                try {
                    $this->invoicing->cancelAllForAppointment((int) $appointment['id'], 'visszatérítés – lemondás');
                } catch (\Throwable $e) {
                    $this->logger->error('A foglalás bizonylatának sztornója sikertelen (foglalás {id}).', ['id' => $appointment['id'], 'exception' => $e]);
                }
            } else {
                // A lemondás mindenképp megtörténik, de jelezzük, hogy a visszatérítés emberi beavatkozást igényel.
                $this->notifications->notify(
                    (int) $appointment['business_id'],
                    'refund_failed',
                    'A lemondott foglalás online fizetését nem sikerült automatikusan visszatéríteni – intézd a Stripe felületén.',
                    '/business/' . $appointment['business_id'] . '/appointments/' . $appointment['id'],
                );
            }
        }
        $this->appointments->update((int) $appointment['id'], $values, $this->stamp());

        if ($old !== $status) {
            $this->activity->record((int) $appointment['business_id'], 'updated', 'Appointment', (int) $appointment['id'], 'Foglalás #' . $appointment['id'] . ' (' . substr((string) $appointment['starts_at'], 0, 16) . ')', ['status' => ['old' => $old, 'new' => $status]]);
            $this->events->dispatch(new AppointmentStatusChanged((int) $appointment['id'], $old, $status));

            // Lemondáskor az ügyfél értesítést kap; megerősítéskor jóváhagyó levél megy.
            $updated = $this->appointments->findById((int) $appointment['id']) ?? $appointment;
            if ($status === 'cancelled') {
                $this->mails->sendCancelled($updated);
            } elseif ($status === 'confirmed') {
                $this->mails->sendApproved($updated);
            }
        }

        return $refunded;
    }

    /**
     * Aktív szolgáltatás + aktív munkatárs ebből a vállalkozásból, és a munkatárs végzi is a szolgáltatást.
     *
     * @return array{service: array<string, mixed>, staff: array<string, mixed>}
     */
    public function resolveBookable(int $businessId, int $serviceId, int $staffId, bool $allowGroup = false): array
    {
        $service = $this->services->find($businessId, $serviceId);
        $service = $service !== null && $service['is_active'] ? $service : null;
        $staff = $this->staff->find($businessId, $staffId);
        $staff = $staff !== null && $staff['is_active'] ? $staff : null;

        if ($service === null || $staff === null) {
            throw ApiException::field($service !== null ? 'staff_id' : 'service_id', 'Nem foglalható szolgáltatás vagy munkatárs.');
        }
        if ($service['is_group'] && !$allowGroup) {
            throw ApiException::field('service_id', 'Ez egy csoportos alkalom: válassz az alkalmak közül.');
        }
        // A pálya / terem csak bérlés-szolgáltatásra foglalható, a személy pedig csak a többire.
        if ((bool) $service['is_rental'] !== ($staff['kind'] === 'resource')) {
            throw ApiException::field('staff_id', $service['is_rental']
                ? 'Bérlés-szolgáltatást csak pályára / terembe lehet foglalni.'
                : 'Pályára / terembe csak bérlés-szolgáltatás foglalható.');
        }
        if (!in_array((int) $service['id'], $this->staff->currentServiceIds((int) $staff['id']), true)) {
            throw ApiException::field('staff_id', 'Ez a munkatárs nem végzi ezt a szolgáltatást.');
        }

        return ['service' => $service, 'staff' => $staff];
    }

    /** @return array<string, mixed> */
    private function resolveCustomer(int $businessId, AppointmentCreateRequest $request, string $stamp): array
    {
        if ($request->customerId !== null && $request->customerId > 0) {
            // Létezőként csak olyan ügyfél választható, akinek MÁR van foglalása ennél a vállalkozásnál –
            // különben egy tetszőleges customer_id-vel idegen vállalkozás ügyfelének adatai kerülnének ide.
            if (!$this->appointments->customerHasAppointment($businessId, $request->customerId)) {
                throw ApiException::field('customer_id', 'Ismeretlen ügyfél.');
            }

            return $this->appointments->customer($request->customerId) ?? throw ApiException::field('customer_id', 'Ismeretlen ügyfél.');
        }

        return $this->appointments->firstOrCreateCustomer((string) $request->customerEmail, (string) $request->customerName, $request->customerPhone, $stamp);
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
