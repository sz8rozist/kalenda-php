<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\ServiceRequest;
use App\Http\Fields;
use App\Offering\ServiceCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Szolgáltatások. */
#[Route('/api/v1/businesses/{business}/services', requirements: ['business' => '\d+'])]
final class ServiceController extends AbstractController
{
    public function __construct(private readonly ServiceCatalog $catalog)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business): JsonResponse
    {
        return new JsonResponse($this->catalog->list($business));
    }

    #[Route('', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload(validationGroups: ['Default', 'create'])] ServiceRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->catalog->create($business, $dto, Fields::present($request)), 201);
    }

    #[Route('/{service}', requirements: ['service' => '\d+'], methods: ['GET'])]
    public function show(int $business, int $service): JsonResponse
    {
        return new JsonResponse($this->catalog->show($business, $service));
    }

    #[Route('/{service}', requirements: ['service' => '\d+'], methods: ['PATCH'])]
    public function patch(int $business, int $service, #[MapRequestPayload] ServiceRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->catalog->update($business, $service, $dto, Fields::present($request)));
    }

    #[Route('/{service}', requirements: ['service' => '\d+'], methods: ['PUT'])]
    public function put(int $business, int $service, #[MapRequestPayload(validationGroups: ['Default', 'create'])] ServiceRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->catalog->update($business, $service, $dto, Fields::present($request)));
    }

    #[Route('/{service}', requirements: ['service' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $service): JsonResponse
    {
        return new JsonResponse($this->catalog->delete($business, $service));
    }
}
