<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\PublicGroupBookRequest;
use App\GroupSessions\PublicGroupSessions;
use App\Http\Throttle;
use App\PublicBooking\PublicAppointmentMapper;
use App\PublicBooking\PublicBookingService;
use App\PublicBooking\PublicBusinesses;
use App\PublicBooking\PublicRentals;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Csoportos alkalmak és pálya- / terembérlés a nyilvános foglalási oldalon (hitelesítés nélkül). */
#[Route('/api/v1/public/businesses/{slug}')]
final class PublicGroupSessionController extends AbstractController
{
    public function __construct(
        private readonly PublicGroupSessions $groupSessions,
        private readonly PublicRentals $rentals,
        private readonly PublicBookingService $booking,
        private readonly PublicBusinesses $businesses,
        private readonly PublicAppointmentMapper $mapper,
        private readonly Throttle $throttle,
    ) {
    }

    #[Route('/group-sessions', methods: ['GET'])]
    public function index(string $slug, Request $request): JsonResponse
    {
        $this->throttle->public($request);

        return new JsonResponse($this->groupSessions->upcoming($slug));
    }

    /** Jelentkezés egy csoportos alkalomra: a szolgáltatás, az oktató és az időpont az alkalomból jön. */
    #[Route('/group-sessions/{groupSession}/bookings', requirements: ['groupSession' => '\d+'], methods: ['POST'])]
    public function book(string $slug, int $groupSession, #[MapRequestPayload] PublicGroupBookRequest $dto, Request $request): JsonResponse
    {
        $this->throttle->publicWrite($request);
        $result = $this->booking->bookGroupSession($this->businesses->activeBySlug($slug), $groupSession, $dto);

        return new JsonResponse([
            'appointment' => $this->mapper->map($result['appointment']),
            'manage_token' => $result['appointment']['manage_token'],
            'requires_payment' => $result['checkout_url'] !== null,
            'checkout_url' => $result['checkout_url'],
            'payment_notice' => $result['payment_notice'],
        ], 201);
    }

    /** Pálya- / terembérlés: a szabad kezdések a meglévő `slots` (duration_minutes-szal), a foglalás a `bookings` (duration_minutes mezővel). */
    #[Route('/rentals', methods: ['GET'])]
    public function rentals(string $slug, Request $request): JsonResponse
    {
        $this->throttle->public($request);

        return new JsonResponse($this->rentals->list($slug));
    }
}
