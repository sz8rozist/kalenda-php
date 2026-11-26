<?php

declare(strict_types=1);

namespace App\PublicBooking;

use App\Booking\AppointmentBooking;
use App\Booking\AppointmentMails;
use App\Booking\AppointmentRepository;
use App\Booking\Availability;
use App\Business\Deposits;
use App\Customers\CustomerProfiles;
use App\Passes\PassRedemption;
use App\Payments\StripePayments;
use App\Dto\Request\PublicBookRequest;
use App\Dto\Request\PublicGroupBookRequest;
use App\GroupSessions\GroupSessionRepository;
use App\GroupSessions\GroupSessionService;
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
 * Ha a szolgáltatás előleget kérne, a foglalás 503-mal elutasítódik.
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
        private readonly GroupSessionRepository $groupSessions,
        private readonly CustomerProfiles $customerProfiles,
        private readonly PassRedemption $passes,
        private readonly StripePayments $stripePayments,
    ) {
    }

    /** A foglaláskor adott marketing-hozzájárulás rögzítése (csak bejelölve; a visszavonás a leiratkozó linken / az ügyfél-adatlapon megy). */
    private function recordMarketingConsent(int $businessId, int $customerId, ?bool $consent): void
    {
        if ($consent !== true) {
            return;
        }
        $profile = $this->customerProfiles->profileFor($businessId, $customerId);
        if (!(bool) $profile['marketing_consent']) {
            $this->customerProfiles->setMarketingConsent($profile, true);
        }
    }

    /**
     * @return array{appointment: array<string, mixed>, checkout_url: ?string, payment_notice: ?string}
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
        $passCode = $request->passCode !== null && trim($request->passCode) !== '' ? $request->passCode : null;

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

        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $date = new \DateTimeImmutable((string) $request->date?->format('Y-m-d'));
        $time = (string) $request->time;

        $result = $this->db->transactional(function () use ($business, $businessId, $request, $service, $staff, $addons, $addonsPrice, $addonsMinutes, $rentalExtra, $totalPrice, $stamp, $date, $time, $passCode): array {
            $customer = $this->appointments->firstOrCreateCustomer((string) $request->customerEmail, (string) $request->customerName, $request->customerPhone, $stamp);
            $this->recordMarketingConsent($businessId, (int) $customer['id'], $request->marketingConsent);
            $pass = $this->lockPass($businessId, $passCode, $service);
            // A bérlettel / utalvánnyal fedezett foglalás nem kér online fizetést; egyébként az előleg (a no-show múlt is számít).
            $deposit = $pass !== null ? 0 : $this->depositFor($business, $service, (int) $customer['id'], $totalPrice);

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
                'payment_status' => $deposit > 0 ? 'pending' : 'not_required',
                'payment_amount_huf' => $deposit > 0 ? $deposit : null,
                'customer_pass_id' => $pass['pass']['id'] ?? null,
            ], $stamp);

            // Keret levonása MOST, a tranzakción belül – lemondáskor az esemény-figyelő adja vissza.
            if ($pass !== null) {
                $this->passes->consume($pass, $service);
            }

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

            [$checkoutUrl, $notice] = $deposit > 0 ? $this->startPayment($id, $deposit, $this->isNoShowDeposit($business, $service, (int) $customer['id'], $totalPrice, $deposit), $request->embedHost, $stamp) : [null, null];

            return ['appointment' => $this->appointments->findById($id) ?? [], 'checkout_url' => $checkoutUrl, 'payment_notice' => $notice];
        });

        // Visszaigazoló levél az ügyfélnek + értesítő a vállalkozásnak (a tranzakció után; a levél hibája nem akasztja meg a foglalást).
        // Előlegnél a levél a fizetés megerősítésekor megy ki.
        if ($result['checkout_url'] === null) {
            $this->mails->sendConfirmation($result['appointment'], true);
        }

        return $result;
    }

    /**
     * Jelentkezés egy csoportos alkalomra: a szolgáltatás, az oktató és az időpont az alkalomból jön. Az alkalom sorát zároljuk
     * (a jelentkezés végéig), így két egyidejű jelentkezés nem léphet túl a férőhelyen.
     *
     * @return array{appointment: array<string, mixed>, checkout_url: ?string, payment_notice: ?string}
     */
    public function bookGroupSession(Business $business, int $groupSessionId, PublicGroupBookRequest $request): array
    {
        $businessId = (int) $business->getId();
        if ($this->hasReachedMonthlyLimit($businessId)) {
            throw ApiException::field('booking', 'Ez a vállalkozás elérte a havi foglalási limitjét.');
        }
        $this->plans->requireFeature($businessId, 'group_sessions');
        // A csoportos alkalom csak akkor foglalható, ha a vállalkozó bekapcsolta (a foglalási oldalon sem jelenik meg másképp).
        if (!$business->isGroupSessionsEnabled()) {
            throw ApiException::field('group_session', 'A csoportos alkalmak jelenleg nem érhetők el.');
        }
        $passCode = $request->passCode !== null && trim($request->passCode) !== '' ? $request->passCode : null;

        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $result = $this->db->transactional(function () use ($business, $businessId, $groupSessionId, $request, $stamp, $passCode): array {
            $session = $this->groupSessions->findForUpdate($groupSessionId);
            if ($session === null || (int) $session['business_id'] !== $businessId) {
                throw ApiException::notFound(sprintf('No query results for model [App\\Models\\GroupSession] %d', $groupSessionId));
            }
            ['service' => $service] = $this->booking->resolveBookable($businessId, (int) $session['service_id'], (int) $session['staff_id'], true);
            $price = GroupSessionService::effectivePrice($session, $service) ?? 0;

            // Az alkalom sorát már zároltuk: a férőhely és az állapot ellenőrzése itt biztonságos.
            if ($session['status'] === 'cancelled') {
                throw ApiException::field('group_session', 'Ez az alkalom elmarad.');
            }
            if (new \DateTimeImmutable($session['starts_at']) <= $this->clock->now()) {
                throw ApiException::field('group_session', 'Erre az alkalomra már nem lehet jelentkezni.');
            }
            $customer = $this->appointments->firstOrCreateCustomer((string) $request->customerEmail, (string) $request->customerName, $request->customerPhone, $stamp);
            $this->recordMarketingConsent($businessId, (int) $customer['id'], $request->marketingConsent);
            if ($this->groupSessions->hasActiveAttendee($groupSessionId, (int) $customer['id'])) {
                throw ApiException::field('group_session', 'Erre az alkalomra már jelentkeztél.');
            }
            if ($this->groupSessions->countActive($groupSessionId) >= (int) $session['capacity']) {
                throw ApiException::field('group_session', 'Ez az alkalom már betelt.');
            }
            $pass = $this->lockPass($businessId, $passCode, $service);
            $deposit = $pass !== null ? 0 : $this->depositFor($business, $service, (int) $customer['id'], $price);

            $id = $this->appointments->insert($businessId, [
                'staff_id' => $session['staff_id'], 'service_id' => $session['service_id'], 'customer_id' => $customer['id'],
                'starts_at' => $session['starts_at'], 'ends_at' => $session['ends_at'], 'status' => 'pending',
                'group_session_id' => $groupSessionId, 'reschedulable' => 0, 'notes' => $request->notes,
                'total_price_huf' => max(0, $price), 'addons_price_huf' => 0,
                'payment_status' => $deposit > 0 ? 'pending' : 'not_required', 'payment_amount_huf' => $deposit > 0 ? $deposit : null,
                'customer_pass_id' => $pass['pass']['id'] ?? null,
            ], $stamp);
            if ($pass !== null) {
                $this->passes->consume($pass, $service);
            }
            [$checkoutUrl, $notice] = $deposit > 0 ? $this->startPayment($id, $deposit, $this->isNoShowDeposit($business, $service, (int) $customer['id'], $price, $deposit), $request->embedHost, $stamp) : [null, null];

            return ['appointment' => $this->appointments->findById($id) ?? [], 'checkout_url' => $checkoutUrl, 'payment_notice' => $notice];
        });

        if ($result['checkout_url'] === null) {
            $this->mails->sendConfirmation($result['appointment'], true);
        }

        return $result;
    }

    /** Az előleg az ügyfél no-show múltját is figyelembe véve: a küszöböt elérő ügyfélnek legalább a no-show előleg jár. @param array<string, mixed> $service */
    private function depositFor(Business $business, array $service, int $customerId, int $price): int
    {
        $normal = $this->deposits->amountFor($business, $service, $price);
        if (!$this->customerProfiles->requiresDeposit($business, $customerId)) {
            return $normal;
        }
        $noShow = (int) ceil($price * $business->getNoShowDepositPercentage() / 100);

        return Deposits::withMinimum(max($normal, $noShow), $price);
    }

    /** @param array<string, mixed> $service */
    private function isNoShowDeposit(Business $business, array $service, int $customerId, int $price, int $deposit): bool
    {
        return $deposit > $this->deposits->amountFor($business, $service, $price);
    }

    /**
     * Stripe Checkout indítása az előleghez (a foglalás tranzakciójában: ha nem sikerül, a foglalás sem jön létre).
     *
     * @return array{0: string, 1: ?string} a Checkout URL-je és a vendégnek szóló megjegyzés
     */
    private function startPayment(int $appointmentId, int $deposit, bool $noShowDeposit, ?string $embedHost, string $stamp): array
    {
        $appointment = $this->appointments->findById($appointmentId) ?? [];
        $session = $this->stripePayments->createAppointmentCheckout($appointment, $deposit, $embedHost);
        if (($session['url'] ?? '') === '') {
            throw new ApiException(502, $session['error'] ?? 'Nem sikerült elindítani a fizetést.');
        }
        $this->appointments->update($appointmentId, ['stripe_checkout_session_id' => $session['session_id']], $stamp);

        return [(string) $session['url'], $noShowDeposit ? 'Korábbi elmaradt időpontjaid miatt ez a foglalás csak előleg megfizetésével érvényes.' : null];
    }

    /**
     * Bérlet / utalvány kód zárolása és ellenőrzése (a foglalás tranzakciójában). Érvénytelen kódnál elutasítunk – a néma
     * figyelmen kívül hagyás váratlan fizetést jelentene.
     *
     * @param array<string, mixed> $service
     *
     * @return array{pass: array<string, mixed>, type: array<string, mixed>}|null
     */
    private function lockPass(int $businessId, ?string $code, array $service): ?array
    {
        if ($code === null) {
            return null;
        }
        $loaded = $this->passes->find($businessId, $code, true);
        if ($loaded === null || !$this->passes->coversService($loaded, $service)) {
            throw ApiException::field('pass_code', 'A megadott bérlet/utalvány kód érvénytelen, lejárt, vagy nem fedezi ezt a szolgáltatást.');
        }

        return $loaded;
    }

    /**
     * A foglalási űrlap előzetes kódellenőrzése: a vendég a beküldés ELŐTT látja, hogy a kódja fedezi-e az időpontot.
     *
     * @param array<string, mixed>|null $service
     *
     * @return array{valid: bool, message: string}
     */
    public function checkPass(int $businessId, string $code, ?array $service): array
    {
        if ($service === null) {
            return ['valid' => false, 'message' => 'Válassz előbb szolgáltatást.'];
        }
        $loaded = $this->passes->find($businessId, $code);
        $invalid = $this->passes->invalidReason($loaded, $service);
        if ($invalid !== null || $loaded === null) {
            return ['valid' => false, 'message' => (string) $invalid];
        }
        $pass = $loaded['pass'];
        $covers = $loaded['type']['kind'] === 'pass'
            ? (int) $pass['sessions_remaining'] . ' alkalom van hátra' . ($pass['expires_at'] !== null ? ', érvényes ' . (new \DateTimeImmutable($pass['expires_at']))->format('Y. m. d.') . '-ig' : '')
            : number_format((int) ($pass['balance_huf'] ?? 0), 0, '', ' ') . ' Ft egyenleg';

        return ['valid' => true, 'message' => $loaded['type']['name'] . ' – ' . $covers . '. A foglalás fedezett, nem kérünk online fizetést.'];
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
