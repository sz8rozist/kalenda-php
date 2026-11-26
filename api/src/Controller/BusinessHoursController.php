<?php

declare(strict_types=1);

namespace App\Controller;

use App\Business\BusinessHoursService;
use App\Dto\Request\BusinessHoursRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Heti nyitvatartás. (A konkrét dátumú szabadságok / zárvatartások a munkatársak fázisához tartoznak.) */
#[Route('/api/v1/businesses/{business}/hours', requirements: ['business' => '\d+'])]
final class BusinessHoursController extends AbstractController
{
    public function __construct(private readonly BusinessHoursService $service)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business): JsonResponse
    {
        return new JsonResponse($this->service->hours($business));
    }

    #[Route('', methods: ['PUT'])]
    public function update(int $business, #[MapRequestPayload] BusinessHoursRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->update($business, $dto));
    }
}
