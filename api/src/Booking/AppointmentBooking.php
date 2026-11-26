<?php

declare(strict_types=1);

namespace App\Booking;

use App\Dto\Request\AppointmentCreateRequest;
use App\Http\ApiException;
use App\Offering\Rentals;
use App\Offering\ServiceRepository;
use App\Staff\StaffRepository;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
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
    ) {
    }

    /**
     * Foglalás felvitele a vállalkozói felületről – rögtön megerősített.
     *
     * @return array<string, mixed> a létrehozott foglalás sora
     */
    public function createByBusiness(int $businessId, AppointmentCreateRequest $request): array
    {
        return $this->db->transactional(function () use ($businessId, $request): array {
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
    }

    /**
     * Státuszváltás. A státusz-kezelők (várólista, bérlet, hűség, készlet…) az `AppointmentStatusChanged` eseményre iratkoznak fel.
     *
     * @param array<string, mixed> $appointment
     *
     * @return bool történt-e visszatérítés (az online fizetés visszatérítése az 5. fázisban jön – addig mindig false)
     */
    public function changeStatus(array $appointment, string $status, bool $refund): bool
    {
        $old = (string) $appointment['status'];
        $this->appointments->update((int) $appointment['id'], ['status' => $status], $this->stamp());

        if ($old !== $status) {
            $this->events->dispatch(new AppointmentStatusChanged((int) $appointment['id'], $old, $status));
        }

        return false;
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
