<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\ReviewSettingsRequest;
use App\Http\Fields;
use App\Reviews\ReviewService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** A beérkezett értékelések és a vélemény-gyűjtés beállításai. */
#[Route('/api/v1/businesses/{business}/reviews', requirements: ['business' => '\d+'])]
final class ReviewController extends AbstractController
{
    public function __construct(private readonly ReviewService $service)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->list($business, $request->query->getInt('page', 0), $request->query->getInt('size', 20)));
    }

    #[Route('/settings', methods: ['PUT'])]
    public function updateSettings(int $business, #[MapRequestPayload] ReviewSettingsRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->updateSettings($business, $dto, Fields::present($request)));
    }
}
