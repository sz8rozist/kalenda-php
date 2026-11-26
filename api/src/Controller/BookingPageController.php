<?php

declare(strict_types=1);

namespace App\Controller;

use App\BookingPage\BookingPageService;
use App\Dto\Request\BookingPageUpdateRequest;
use App\Http\Fields;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** A foglalási oldal tartalma és foglalási módjai a vállalkozó felületén. */
#[Route('/api/v1/businesses/{business}/booking-page', requirements: ['business' => '\d+'])]
final class BookingPageController extends AbstractController
{
    public function __construct(private readonly BookingPageService $service)
    {
    }

    #[Route('', methods: ['GET'])]
    public function show(int $business): JsonResponse
    {
        return new JsonResponse($this->service->show($business));
    }

    #[Route('', methods: ['PUT', 'PATCH'])]
    public function update(int $business, #[MapRequestPayload] BookingPageUpdateRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->update($business, $dto, Fields::present($request)));
    }
}
