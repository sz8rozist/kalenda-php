<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\AppointmentBooking;
use App\Booking\Availability;
use App\Dto\Request\PublicBookRequest;
use App\Dto\Request\PublicCheckPassRequest;
use App\Passes\PassRepository;
use App\Http\ApiException;
use App\Http\Throttle;
use App\Offering\Rentals;
use App\PublicBooking\PublicAppointmentMapper;
use App\PublicBooking\PublicBookingService;
use App\PublicBooking\PublicBusinesses;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Nyilvános foglalási oldal (a vállalkozás slugjával): adatok, szabad időpontok, foglalás. Hitelesítés nélkül. */
#[Route('/api/v1/public/businesses/{slug}')]
final class PublicBookingController extends AbstractController
{
    public function __construct(
        private readonly PublicBusinesses $businesses,
        private readonly PublicBookingService $booking,
        private readonly AppointmentBooking $appointments,
        private readonly Availability $availability,
        private readonly PublicAppointmentMapper $mapper,
        private readonly Throttle $throttle,
        private readonly PassRepository $passes,
    ) {
    }

    #[Route('', methods: ['GET'])]
    public function show(string $slug, Request $request): JsonResponse
    {
        $this->throttle->public($request);

        return new JsonResponse($this->businesses->build($this->businesses->activeBySlug($slug)));
    }

    /** A teljes napi rács a foglalt sávokkal (ld. Availability::slotGrid). */
    #[Route('/slots', methods: ['GET'])]
    public function slots(string $slug, Request $request): JsonResponse
    {
        $this->throttle->public($request);
        $q = $request->query;
        foreach (['service_id', 'staff_id', 'date'] as $required) {
            if (!$q->has($required)) {
                throw ApiException::field($required, 'A mező megadása kötelező.');
            }
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $q->get('date'));
        if ($date === false || $date->format('Y-m-d') !== $q->get('date')) {
            throw ApiException::field('date', 'Az érték formátuma érvénytelen.');
        }

        $business = $this->businesses->activeBySlug($slug);
        ['service' => $service, 'staff' => $staff] = $this->appointments->resolveBookable((int) $business->getId(), $q->getInt('service_id'), $q->getInt('staff_id'));
        $addonIds = array_map('intval', array_filter((array) $q->all('addon_ids'), 'is_scalar'));
        // Bérlésnél nincsenek kiegészítők, az időtartamot a vendég választja.
        $addons = $service['is_rental'] ? [] : $this->booking->selectedAddons((int) $business->getId(), (int) $service['id'], $addonIds);
        $rentalExtra = Rentals::extraMinutes($service, Rentals::resolveMinutes($service, $q->has('duration_minutes') ? $q->getInt('duration_minutes') : null));

        return new JsonResponse($this->availability->slotGrid($staff, $service, $date, (int) array_sum(array_column($addons, 'duration_minutes')) + $rentalExtra));
    }

    /** A bérlet / utalvány kód előzetes ellenőrzése a foglalási űrlapon. */
    #[Route('/check-pass', methods: ['POST'])]
    public function checkPass(string $slug, #[MapRequestPayload] PublicCheckPassRequest $dto, Request $request): JsonResponse
    {
        $this->throttle->publicWrite($request);
        $business = $this->businesses->activeBySlug($slug);
        $service = $this->passes->serviceRow((int) $dto->serviceId);
        if ($service !== null && (int) $service['business_id'] !== (int) $business->getId()) {
            $service = null;
        }

        return new JsonResponse($this->booking->checkPass((int) $business->getId(), (string) $dto->code, $service));
    }

    /** Foglalás. Előleg esetén (5. fázis) a válaszban a Stripe Checkout URL-je jön. */
    #[Route('/bookings', methods: ['POST'])]
    public function store(string $slug, #[MapRequestPayload] PublicBookRequest $dto, Request $request): JsonResponse
    {
        $this->throttle->publicWrite($request);
        $result = $this->booking->book($this->businesses->activeBySlug($slug), $dto);

        return new JsonResponse([
            'appointment' => $this->mapper->map($result['appointment']),
            // A foglalás-kezelő link tokenje (ugyanaz, ami az e-mailben megy).
            'manage_token' => $result['appointment']['manage_token'],
            'requires_payment' => $result['checkout_url'] !== null,
            'checkout_url' => $result['checkout_url'],
            'payment_notice' => $result['payment_notice'],
        ], 201);
    }
}
