<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\WaitlistSubscribeRequest;
use App\Http\Throttle;
use App\Waitlist\PublicWaitlistService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Feliratkozás a várólistára, és leiratkozás a levélben kapott linkkel. */
#[Route('/api/v1/public')]
final class PublicWaitlistController extends AbstractController
{
    public function __construct(private readonly PublicWaitlistService $service, private readonly Throttle $throttle)
    {
    }

    #[Route('/businesses/{slug}/waitlist', methods: ['POST'])]
    public function store(string $slug, #[MapRequestPayload] WaitlistSubscribeRequest $dto, Request $request): JsonResponse
    {
        $this->throttle->publicWrite($request);

        return new JsonResponse(['message' => $this->service->subscribe($slug, $dto)], 201);
    }

    #[Route('/waitlist/{token}', methods: ['DELETE'])]
    public function remove(string $token, Request $request): JsonResponse
    {
        $this->throttle->public($request);

        return new JsonResponse($this->service->remove($token));
    }
}
