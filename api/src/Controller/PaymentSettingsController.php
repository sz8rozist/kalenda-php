<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\PaymentSettingsRequest;
use App\Http\ApiException;
use App\Payments\PaymentSettingsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Online előleg / fizetés beállításai és a Stripe Connect állapota. */
#[Route('/api/v1/businesses/{business}', requirements: ['business' => '\d+'])]
final class PaymentSettingsController extends AbstractController
{
    public function __construct(private readonly PaymentSettingsService $service)
    {
    }

    #[Route('/payment-settings', methods: ['GET'])]
    public function show(int $business): JsonResponse
    {
        return new JsonResponse($this->service->show($business));
    }

    #[Route('/payment-settings', methods: ['PUT'])]
    public function update(int $business, #[MapRequestPayload] PaymentSettingsRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->update($business, $dto));
    }

    /** Az online fizetés ki- / bekapcsolása: kikapcsolva sem előleget, sem bérlet / utalvány vásárlást nem kér a rendszer online. */
    #[Route('/payment-settings/online-payments', methods: ['PUT'])]
    public function setOnlinePayments(int $business, Request $request): JsonResponse
    {
        $enabled = $request->toArray()['enabled'] ?? null;
        if (!is_bool($enabled)) {
            throw ApiException::field('enabled', 'A mező megadása kötelező.');
        }

        return new JsonResponse($this->service->setOnlinePayments($business, $enabled));
    }

    #[Route('/stripe-connect/onboarding-link', methods: ['POST'])]
    public function onboardingLink(int $business): JsonResponse
    {
        return new JsonResponse($this->service->onboardingLink($business));
    }

    #[Route('/stripe-connect/sync', methods: ['POST'])]
    public function sync(int $business): JsonResponse
    {
        return new JsonResponse($this->service->sync($business));
    }

    #[Route('/stripe-connect/dashboard-link', methods: ['POST'])]
    public function dashboardLink(int $business): JsonResponse
    {
        return new JsonResponse($this->service->dashboardLink($business));
    }
}
