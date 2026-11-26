<?php

declare(strict_types=1);

namespace App\PublicBooking;

use App\Booking\AppointmentBooking;
use App\Booking\AppointmentMails;
use App\Booking\AppointmentRepository;
use App\Booking\Availability;
use App\Business\Deposits;
use App\Dto\Request\PublicBookRequest;
use App\Entity\Business;
use App\Http\ApiException;
use App\Offering\Rentals;
use App\Subscription\Plans;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Az ügyfél-oldali (nyilvános) foglalás: időpontfoglalás és a saját foglalás módosítása (a Laravel PublicBookingService).
 *
 * Átmeneti: a bérlet / utalvány beváltás (4. fázis) és az online előleg (Stripe Checkout, 5. fázis) még nincs bekötve;
 * a csoportos alkalomra jelentkezés a 2b-ben jön. Ha a szolgáltatás előleget kérne, a foglalás 503-mal elutasítódik.
 */
final class PublicBookingService
{
    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly AppointmentBooking $booking,
        private readonly AppointmentMails $mails,
        private readonly Availability $availability,
        private readonly Deposits $deposits,
        private readonly Plans $plans,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{appointment: array<string, mixed>, checkout_url: null, payment_notice: null}
     */
    public function book(Business $business, PublicBookRequest $request): array
    {
        $businessId = (int) $business->getId();
        if ($this->hasReachedMonthlyLimit($businessId)) {
            throw ApiException::field('booking', 'Ez a vállalkozás elérte a havi foglalási limitjét.');
        }
        if ($request->date !== null && $request->date->format('Y-m-d') < $this->clock->now()->format('Y-m-d')) {
            throw ApiException::field('date', 'A dátum nem lehet múltbeli.');
        }
        // Bérlet / utalvány: érvénytelen kódnál elutasítjuk – a néma figyelmen kívül hagyás váratlan fizetést jelentene.
        if ($request->passCode !== null && $request->passCode !== '') {
            throw ApiException::field('pass_code', 'A bérlet- és utalvány-beváltás jelenleg nem érhető el.');
        }

        ['service' => $service, 'staff' => $staff] = $this->booking->resolveBookable($businessId, (int) $request->serviceId, (int) $request->staffId);
        if ($service['is_rental'] && !$business->isRentalsEnabled()) {
            throw ApiException::field('service_id', 'A pálya- és terembérlés jelenleg nem érhető el.');
        }

        // Bérlésnél (pálya / terem) a vendég választ időtartamot; az ár az óradíjból jön.
        $rentalMinutes = Rentals::resolveMinutes($service, $request->durationMinutes);
        $rentalExtra = Rentals::extraMinutes($service, $rentalMinutes);

        // Kiegészítők: csak a vállalkozás aktív, ehhez a szolgáltatáshoz rendelt kiegészítői – idegen/inaktív azonosítót
        // csendben kihagyunk. Bérlésnél nincsenek kiegészítők.
        $addons = $service['is_rental'] ? [] : $this->selectedAddons($businessId, (int) $service['id'], $request->addonIds ?? []);
        $addonsPrice = (int) array_sum(array_column($addons, 'price_huf'));
        $addonsMinutes = (int) array_sum(array_column($addons, 'duration_minutes'));
        $totalPrice = Rentals::price($service, $rentalMinutes) + $addonsPrice;

        if ($this->deposits->amountFor($business, $service, $totalPrice) > 0) {
            throw new ApiException(503, 'Az online előleg-fizetés jelenleg nem érhető el. Kérjük, próbáld később, vagy keresd a vállalkozást.');
        }

        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $date = new \DateTimeImmutable((string) $request->date?->format('Y-m-d'));
        $time = (string) $request->time;

        $created = $this->db->transactional(function () use ($businessId, $request, $service, $staff, $addons, $addonsPrice, $addonsMinutes, $rentalExtra, $totalPrice, $stamp, $date, $time): array {
            $customer = $this->appointments->firstOrCreateCustomer((string) $request->customerEmail, (string) $request->customerName, $request->customerPhone, $stamp);

            // A munkatárs sorának zárolása: két egyidejű foglalás ne kaphassa meg ugyanazt az idősávot (ellenőrzés és mentés között).
            $this->appointments->lockStaff((int) $staff['id']);
            if (!in_array($time, $this->availability->availableSlots($staff, $service, $date, $addonsMinutes + $rentalExtra), true)) {
                throw ApiException::field('time', 'Ez az időpont már foglalt.');
            }

            $startsAt = $date->modify($time);
            $id = $this->appointments->insert($businessId, [
                'staff_id' => $staff['id'],
                'service_id' => $service['id'],
                'customer_id' => $customer['id'],
                'starts_at' => $startsAt->format('Y-m-d H:i:s'),
                'ends_at' => $startsAt->modify('+' . ((int) $service['duration_minutes'] + $addonsMinutes + $rentalExtra) . ' minutes')->format('Y-m-d H:i:s'),
                'status' => 'pending',
                'reschedulable' => (int) !$service['is_rental'],
                'notes' => $request->notes,
                'total_price_huf' => max(0, $totalPrice),
                'addons_price_huf' => $addonsPrice,
                'payment_status' => 'not_required',
            ], $stamp);

            // Kiegészítők pillanatképe (név, ár, időtartam a foglaláskor).
            foreach ($addons as $addon) {
                $this->db->insert('appointment_addons', [
                    'appointment_id' => $id, 'service_addon_id' => $addon['id'], 'name' => $addon['name'],
                    'price_huf' => $addon['price_huf'], 'duration_minutes' => $addon['duration_minutes'], 'created_at' => $stamp, 'updated_at' => $stamp,
                ]);
            }

            // Várólistáról érkezett (ugyanaz az e-mail + szolgáltatás): a bejegyzését lezárjuk, hogy a lejáratás ne az ő időpontját adja tovább.
            $this->db->executeStatement(
                "UPDATE waitlist SET status = 'booked', updated_at = ? WHERE business_id = ? AND service_id = ? AND customer_email = ? AND status IN ('waiting', 'notified')",
                [$stamp, $businessId, $service['id'], $customer['email']],
            );

            return $this->appointments->findById($id) ?? [];
        });

        // Visszaigazoló levél az ügyfélnek + értesítő a vállalkozásnak (a tranzakció után; a levél hibája nem akasztja meg a foglalást).
        $this->mails->sendConfirmation($created, true);

        return ['appointment' => $created, 'checkout_url' => null, 'payment_notice' => null];
    }

    /**
     * Az ügyfél saját foglalásának áthelyezése (a kezelő linkről).
     *
     * @param array<string, mixed> $appointment
     */
    public function reschedule(array $appointment, \DateTimeImmutable $date, string $time, ?string $notes): void
    {
        $this->booking->move($appointment, $date, $time, 'Ez az időpont már nem szabad. Válassz másikat.');
        if ($notes !== null) {
            $this->appointments->update((int) $appointment['id'], ['notes' => $notes], $this->clock->now()->format('Y-m-d H:i:s'));
        }
        // A vállalkozás értesítője.
        $this->mails->sendBusinessNotification($this->appointments->findById((int) $appointment['id']) ?? $appointment);
    }

    /**
     * A kért kiegészítők közül csak az érvényesek: a vállalkozásé, aktív, és ehhez a szolgáltatáshoz rendelt.
     *
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    public function selectedAddons(int $businessId, int $serviceId, array $ids): array
    {
        if ($ids === [] || !$this->plans->hasFeature($businessId, 'addons')) {
            return [];
        }

        return $this->db->fetchAllAssociative(
            'SELECT a.* FROM service_addons a JOIN service_addon_service l ON l.service_addon_id = a.id
             WHERE a.business_id = ? AND a.is_active = 1 AND l.service_id = ? AND a.id IN (?) ORDER BY a.id',
            [$businessId, $serviceId, array_map('intval', $ids)],
            [\Doctrine\DBAL\ParameterType::INTEGER, \Doctrine\DBAL\ParameterType::INTEGER, ArrayParameterType::INTEGER],
        );
    }

    /** A havi foglalási limit elérése (a csomag appointments_per_month korlátja, az e hónapban létrehozott foglalások alapján). */
    private function hasReachedMonthlyLimit(int $businessId): bool
    {
        if (!$this->plans->billingIsLive()) {
            return false;
        }
        $limit = Plans::limits($this->plans->planKey($businessId))['appointments_per_month'] ?? 0;
        if (!is_int($limit) || $limit === -1) {
            return false;
        }
        $monthStart = $this->clock->now()->modify('first day of this month')->setTime(0, 0);
        $count = (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM appointments WHERE business_id = ? AND created_at >= ? AND created_at < ?',
            [$businessId, $monthStart->format('Y-m-d H:i:s'), $monthStart->modify('+1 month')->format('Y-m-d H:i:s')],
        );

        return $count >= $limit;
    }
}
