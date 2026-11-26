<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\RegisterCloseRequest;
use App\Dto\Request\RegisterPayAppointmentRequest;
use App\Dto\Request\RegisterRecordPaymentRequest;
use App\Dto\Request\RegisterReopenRequest;
use App\Register\RegisterService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Pénztár (csomag: register): napi forgalom, helyszíni fizetések, befizetés / kivét, napi zárás. */
#[Route('/api/v1/businesses/{business}/register', requirements: ['business' => '\d+'])]
final class RegisterController extends AbstractController
{
    public function __construct(private readonly RegisterService $service)
    {
    }

    #[Route('', methods: ['GET'])]
    public function show(int $business, Request $request): JsonResponse
    {
        $date = $request->query->get('date');

        return new JsonResponse($this->service->day($business, is_string($date) && $date !== '' ? $date : null));
    }

    #[Route('/appointments/{appointment}/pay', requirements: ['appointment' => '\d+'], methods: ['POST'])]
    public function payAppointment(int $business, int $appointment, #[MapRequestPayload] RegisterPayAppointmentRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->payAppointment($business, $appointment, $dto), Response::HTTP_CREATED);
    }

    #[Route('/payments', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] RegisterRecordPaymentRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->record($business, $dto), Response::HTTP_CREATED);
    }

    #[Route('/payments/{payment}', requirements: ['payment' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $payment): JsonResponse
    {
        return new JsonResponse($this->service->delete($business, $payment));
    }

    #[Route('/close', methods: ['POST'])]
    public function close(int $business, #[MapRequestPayload] RegisterCloseRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->close($business, $dto), Response::HTTP_CREATED);
    }

    #[Route('/reopen', methods: ['POST'])]
    public function reopen(int $business, #[MapRequestPayload] RegisterReopenRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->reopen($business, $dto));
    }
}
