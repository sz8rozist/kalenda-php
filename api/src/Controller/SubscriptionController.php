<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiException;
use App\Payments\SubscriptionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** A vállalkozás Kalenda-előfizetése (csak HTTP-leképezés). */
#[Route('/api/v1/businesses/{business}/subscription', requirements: ['business' => '\d+'])]
final class SubscriptionController extends AbstractController
{
    public function __construct(private readonly SubscriptionService $service)
    {
    }

    #[Route('', methods: ['GET'])]
    public function show(int $business): JsonResponse
    {
        return new JsonResponse($this->service->show($business));
    }

    /** Fizetős csomagra váltás – Stripe Checkout URL. */
    #[Route('/checkout', methods: ['POST'])]
    public function checkout(int $business, Request $request): JsonResponse
    {
        $plan = $request->toArray()['plan'] ?? null;
        if (!is_string($plan) || $plan === '') {
            throw ApiException::field('plan', 'A mező megadása kötelező.');
        }
        if (!in_array($plan, ['basic', 'professional'], true)) {
            throw ApiException::field('plan', 'A mező értéke érvénytelen.');
        }

        return new JsonResponse($this->service->checkout($business, $plan));
    }

    /** Visszatérés a Checkoutból: itt is szinkronizálunk, hogy ne lássa pár másodpercig a régi csomagot. */
    #[Route('/confirm', methods: ['POST'])]
    public function confirm(int $business, Request $request): JsonResponse
    {
        $sessionId = $request->toArray()['session_id'] ?? null;
        if (!is_string($sessionId) || $sessionId === '') {
            throw ApiException::field('session_id', 'A mező megadása kötelező.');
        }
        if (mb_strlen($sessionId) > 255) {
            throw ApiException::field('session_id', 'A mező mérete legfeljebb 255 karakter lehet.');
        }

        return new JsonResponse($this->service->confirm($business, $sessionId));
    }

    #[Route('/cancel', methods: ['POST'])]
    public function cancel(int $business): JsonResponse
    {
        return new JsonResponse($this->service->cancel($business));
    }

    #[Route('/resume', methods: ['POST'])]
    public function resume(int $business): JsonResponse
    {
        return new JsonResponse($this->service->resume($business));
    }

    /** Stripe Billing Portal (számlák, kártya) – URL. */
    #[Route('/portal', methods: ['POST'])]
    public function portal(int $business): JsonResponse
    {
        return new JsonResponse($this->service->portal($business));
    }
}
