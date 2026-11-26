<?php

declare(strict_types=1);

namespace App\Controller;

use App\Passes\PublicPassService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use App\Http\Throttle;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use App\Dto\Request\PassCheckoutRequest;
use Symfony\Component\Routing\Attribute\Route;

/** Bérlet / utalvány megtekintése (a nyomtatható utalvány-oldal is ez). Az online vásárlás a Stripe-fázisban jön. */
#[Route('/api/v1/public')]
final class PublicPassController extends AbstractController
{
    public function __construct(private readonly PublicPassService $service, private readonly Throttle $throttle)
    {
    }

    /** Online vásárlás indítása: a válasz a Stripe Checkout címe. */
    #[Route('/businesses/{slug}/passes/checkout', methods: ['POST'])]
    public function checkout(string $slug, #[MapRequestPayload] PassCheckoutRequest $dto, Request $request): JsonResponse
    {
        $this->throttle->publicWrite($request);

        return new JsonResponse($this->service->checkout($slug, [
            'pass_type_id' => $dto->passTypeId, 'email' => $dto->email, 'recipient_name' => $dto->recipientName,
            'recipient_email' => $dto->recipientEmail, 'sender_name' => $dto->senderName, 'gift_message' => $dto->giftMessage,
        ]), 201);
    }

    #[Route('/passes/{uuid}', methods: ['GET'])]
    public function show(string $uuid): JsonResponse
    {
        return new JsonResponse($this->service->show($uuid));
    }
}
