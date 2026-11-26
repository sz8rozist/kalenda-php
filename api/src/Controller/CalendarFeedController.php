<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\CalendarFeedService;
use App\Business\BusinessAccess;
use App\Http\Throttle;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** Naptár-feed: a nyilvános .ics (tokennel) és a vállalkozó beállító végpontjai. */
final class CalendarFeedController extends AbstractController
{
    public function __construct(
        private readonly CalendarFeedService $feeds,
        private readonly BusinessAccess $access,
        private readonly Throttle $throttle,
    ) {
    }

    #[Route('/calendar-feed/business/{token}.ics', methods: ['GET'], requirements: ['token' => '[A-Za-z0-9]+'])]
    public function businessFeed(string $token, Request $request): Response
    {
        $this->throttle->calendarFeed($request);

        return $this->ics($this->feeds->businessFeed($token));
    }

    #[Route('/calendar-feed/staff/{token}.ics', methods: ['GET'], requirements: ['token' => '[A-Za-z0-9]+'])]
    public function staffFeed(string $token, Request $request): Response
    {
        $this->throttle->calendarFeed($request);

        return $this->ics($this->feeds->staffFeed($token));
    }

    #[Route('/api/v1/businesses/{business}/calendar-sync', methods: ['GET'], requirements: ['business' => '\d+'])]
    public function show(int $business): JsonResponse
    {
        $this->access->owned($business);

        return new JsonResponse(['feed_url' => $this->feeds->businessUrl($business)]);
    }

    #[Route('/api/v1/businesses/{business}/calendar-sync/regenerate', methods: ['POST'], requirements: ['business' => '\d+'])]
    public function regenerate(int $business): JsonResponse
    {
        $this->access->owned($business);

        return new JsonResponse(['feed_url' => $this->feeds->regenerateBusiness($business)]);
    }

    private function ics(?string $body): Response
    {
        if ($body === null) {
            throw new NotFoundHttpException();
        }

        return new Response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="naptar.ics"',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
