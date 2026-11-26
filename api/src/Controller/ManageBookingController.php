<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\PublicRescheduleRequest;
use App\Http\ApiException;
use App\Http\Throttle;
use App\PublicBooking\ManageBookingService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Az ügyfél saját foglalása (kezelő link / lemondó link), jelszó nélkül. */
#[Route('/api/v1/public')]
final class ManageBookingController extends AbstractController
{
    public function __construct(private readonly ManageBookingService $service, private readonly Throttle $throttle)
    {
    }

    #[Route('/bookings/{token}', methods: ['GET'])]
    public function show(string $token, Request $request): JsonResponse
    {
        $this->throttle->public($request);

        return new JsonResponse($this->service->show($token));
    }

    /** Szabad időpontok áthelyezéshez – a foglalás saját szolgáltatására és munkatársára. */
    #[Route('/bookings/{token}/slots', methods: ['GET'])]
    public function slots(string $token, Request $request): JsonResponse
    {
        $this->throttle->public($request);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $request->query->get('date'));
        if ($date === false || $date->format('Y-m-d') !== $request->query->get('date')) {
            throw ApiException::field('date', 'Az érték formátuma érvénytelen.');
        }

        return new JsonResponse($this->service->slots($token, $date));
    }

    #[Route('/bookings/{token}', methods: ['PATCH'])]
    public function reschedule(string $token, #[MapRequestPayload] PublicRescheduleRequest $dto, Request $request): JsonResponse
    {
        $this->throttle->publicWrite($request);

        return new JsonResponse($this->service->reschedule($token, $dto));
    }

    #[Route('/bookings/{token}/cancel', methods: ['POST'])]
    public function cancel(string $token, Request $request): JsonResponse
    {
        $this->throttle->publicWrite($request);

        return new JsonResponse($this->service->cancelByManageToken($token));
    }

    /** Visszatérés a Stripe Checkoutból; a session_id-t a szerver ellenőrzi. */
    #[Route('/bookings/{token}/payment/confirm', methods: ['POST'])]
    public function confirmPayment(string $token, Request $request): JsonResponse
    {
        $this->throttle->publicWrite($request);
        $sessionId = $request->toArray()['session_id'] ?? null;
        if (!is_string($sessionId) || trim($sessionId) === '' || mb_strlen($sessionId) > 255) {
            throw ApiException::field('session_id', 'A mező megadása kötelező.');
        }

        return new JsonResponse($this->service->confirmPayment($token, $sessionId));
    }

    #[Route('/cancellations/{token}', methods: ['GET'])]
    public function showByCancelToken(string $token, Request $request): JsonResponse
    {
        $this->throttle->public($request);

        return new JsonResponse($this->service->showByCancelToken($token));
    }

    #[Route('/cancellations/{token}', methods: ['POST'])]
    public function cancelByCancelToken(string $token, Request $request): JsonResponse
    {
        $this->throttle->publicWrite($request);

        return new JsonResponse($this->service->cancelByCancelToken($token));
    }
}
