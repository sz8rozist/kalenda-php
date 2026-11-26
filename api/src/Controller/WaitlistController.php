<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiException;
use App\Waitlist\WaitlistService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** A várólista a vállalkozó felületén: lista, kézi értesítés, eltávolítás (csomag: waitlist). */
#[Route('/api/v1/businesses/{business}/waitlist', requirements: ['business' => '\d+'])]
final class WaitlistController extends AbstractController
{
    public function __construct(private readonly WaitlistService $service)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        $status = $request->query->get('status');
        if ($status !== null && !in_array($status, ['waiting', 'notified', 'booked', 'expired'], true)) {
            throw ApiException::field('status', 'A mező értéke érvénytelen.');
        }

        return new JsonResponse($this->service->list(
            $business,
            $status,
            $request->query->has('service_id') ? $request->query->getInt('service_id') : null,
            $request->query->getInt('page', 0),
            $request->query->getInt('size', 25),
        ));
    }

    #[Route('/{entry}/notify', requirements: ['entry' => '\d+'], methods: ['POST'])]
    public function notifyEntry(int $business, int $entry): JsonResponse
    {
        return new JsonResponse($this->service->notifyEntry($business, $entry));
    }

    #[Route('/{entry}', requirements: ['entry' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $entry): JsonResponse
    {
        return new JsonResponse($this->service->remove($business, $entry));
    }
}
