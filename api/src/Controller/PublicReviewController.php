<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\ReviewSubmitRequest;
use App\Http\Throttle;
use App\Reviews\PublicReviewService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Értékelés a foglalás után kiküldött linkről (token). */
#[Route('/api/v1/public/reviews/{token}')]
final class PublicReviewController extends AbstractController
{
    public function __construct(private readonly PublicReviewService $service, private readonly Throttle $throttle)
    {
    }

    #[Route('', methods: ['GET'])]
    public function show(string $token, Request $request): JsonResponse
    {
        $this->throttle->public($request);

        return new JsonResponse($this->service->show($token));
    }

    #[Route('', methods: ['POST'])]
    public function submit(string $token, #[MapRequestPayload] ReviewSubmitRequest $dto, Request $request): JsonResponse
    {
        $this->throttle->public($request);

        return new JsonResponse($this->service->submit($token, $dto));
    }
}
