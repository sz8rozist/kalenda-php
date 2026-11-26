<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\LoyaltyAdjustRequest;
use App\Dto\Request\LoyaltySettingsRequest;
use App\Loyalty\LoyaltyService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Hűségprogram (csomag: loyalty): beállítások, ranglista, valamint ügyfelenkénti beváltás / korrekció. */
#[Route('/api/v1/businesses/{business}', requirements: ['business' => '\d+'])]
final class LoyaltyController extends AbstractController
{
    public function __construct(private readonly LoyaltyService $service)
    {
    }

    #[Route('/loyalty', methods: ['GET'])]
    public function index(int $business): JsonResponse
    {
        return new JsonResponse($this->service->overview($business));
    }

    #[Route('/loyalty/settings', methods: ['PUT'])]
    public function updateSettings(int $business, #[MapRequestPayload] LoyaltySettingsRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->updateSettings($business, $dto));
    }

    #[Route('/customers/{customer}/loyalty/redeem', requirements: ['customer' => '\d+'], methods: ['POST'])]
    public function redeem(int $business, int $customer): JsonResponse
    {
        return new JsonResponse($this->service->redeem($business, $customer));
    }

    #[Route('/customers/{customer}/loyalty/adjust', requirements: ['customer' => '\d+'], methods: ['POST'])]
    public function adjust(int $business, int $customer, #[MapRequestPayload] LoyaltyAdjustRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->adjust($business, $customer, $dto));
    }
}
