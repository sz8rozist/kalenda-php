<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\StaffHoursRequest;
use App\Dto\Request\StaffRequest;
use App\Dto\Request\StaffServicesRequest;
use App\Http\Fields;
use App\Staff\StaffCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Munkatársak (és pályák / termek): adatok, munkaidő, szolgáltatások, alkalmazotti fiók. */
#[Route('/api/v1/businesses/{business}/staff', requirements: ['business' => '\d+'])]
final class StaffController extends AbstractController
{
    public function __construct(private readonly StaffCatalog $catalog)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business): JsonResponse
    {
        return new JsonResponse($this->catalog->list($business));
    }

    #[Route('', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload(validationGroups: ['Default', 'create'])] StaffRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->catalog->create($business, $dto, Fields::present($request)), 201);
    }

    #[Route('/{staff}', requirements: ['staff' => '\d+'], methods: ['GET'])]
    public function show(int $business, int $staff): JsonResponse
    {
        return new JsonResponse($this->catalog->show($business, $staff));
    }

    #[Route('/{staff}', requirements: ['staff' => '\d+'], methods: ['PATCH'])]
    public function patch(int $business, int $staff, #[MapRequestPayload] StaffRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->catalog->update($business, $staff, $dto, Fields::present($request)));
    }

    #[Route('/{staff}', requirements: ['staff' => '\d+'], methods: ['PUT'])]
    public function put(int $business, int $staff, #[MapRequestPayload(validationGroups: ['Default', 'create'])] StaffRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->catalog->update($business, $staff, $dto, Fields::present($request)));
    }

    #[Route('/{staff}', requirements: ['staff' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $staff): JsonResponse
    {
        return new JsonResponse($this->catalog->delete($business, $staff));
    }

    #[Route('/{staff}/hours', requirements: ['staff' => '\d+'], methods: ['GET'])]
    public function hours(int $business, int $staff): JsonResponse
    {
        return new JsonResponse($this->catalog->hours($business, $staff));
    }

    #[Route('/{staff}/hours', requirements: ['staff' => '\d+'], methods: ['PUT'])]
    public function updateHours(int $business, int $staff, #[MapRequestPayload] StaffHoursRequest $dto): JsonResponse
    {
        return new JsonResponse($this->catalog->updateHours($business, $staff, $dto));
    }

    #[Route('/{staff}/services', requirements: ['staff' => '\d+'], methods: ['PUT'])]
    public function updateServices(int $business, int $staff, #[MapRequestPayload] StaffServicesRequest $dto): JsonResponse
    {
        return new JsonResponse($this->catalog->updateServices($business, $staff, $dto));
    }

    #[Route('/{staff}/invite', requirements: ['staff' => '\d+'], methods: ['POST'])]
    public function invite(int $business, int $staff): JsonResponse
    {
        return new JsonResponse($this->catalog->invite($business, $staff));
    }

    #[Route('/{staff}/access', requirements: ['staff' => '\d+'], methods: ['DELETE'])]
    public function revokeAccess(int $business, int $staff): JsonResponse
    {
        return new JsonResponse($this->catalog->revokeAccess($business, $staff));
    }
}
