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

    #[Route('/logo', methods: ['POST'])]
    public function uploadLogo(int $business, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->uploadLogo($business, $request->files->get('file')));
    }

    #[Route('/logo', methods: ['DELETE'])]
    public function deleteLogo(int $business): JsonResponse
    {
        return new JsonResponse($this->service->deleteLogo($business));
    }

    #[Route('/cover', methods: ['POST'])]
    public function uploadCover(int $business, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->uploadCover($business, $request->files->get('file')));
    }

    #[Route('/cover', methods: ['DELETE'])]
    public function deleteCover(int $business): JsonResponse
    {
        return new JsonResponse($this->service->deleteCover($business));
    }

    #[Route('/staff/{staff}/photo', requirements: ['staff' => '\d+'], methods: ['POST'])]
    public function uploadStaffPhoto(int $business, int $staff, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->uploadStaffPhoto($business, $staff, $request->files->get('file')));
    }

    #[Route('/staff/{staff}/photo', requirements: ['staff' => '\d+'], methods: ['DELETE'])]
    public function deleteStaffPhoto(int $business, int $staff): JsonResponse
    {
        return new JsonResponse($this->service->deleteStaffPhoto($business, $staff));
    }

    #[Route('/services/{service}/image', requirements: ['service' => '\d+'], methods: ['POST'])]
    public function uploadServiceImage(int $business, int $service, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->uploadServiceImage($business, $service, $request->files->get('file')));
    }

    #[Route('/services/{service}/image', requirements: ['service' => '\d+'], methods: ['DELETE'])]
    public function deleteServiceImage(int $business, int $service): JsonResponse
    {
        return new JsonResponse($this->service->deleteServiceImage($business, $service));
    }

    #[Route('', methods: ['PUT', 'PATCH'])]
    public function update(int $business, #[MapRequestPayload] BookingPageUpdateRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->update($business, $dto, Fields::present($request)));
    }
}
