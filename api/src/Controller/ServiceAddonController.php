<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\ServiceAddonRequest;
use App\Offering\ServiceAddonCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Foglaláskor választható kiegészítők. */
#[Route('/api/v1/businesses/{business}/service-addons', requirements: ['business' => '\d+'])]
final class ServiceAddonController extends AbstractController
{
    public function __construct(private readonly ServiceAddonCatalog $catalog)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business): JsonResponse
    {
        return new JsonResponse($this->catalog->list($business));
    }

    #[Route('', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] ServiceAddonRequest $dto): JsonResponse
    {
        return new JsonResponse($this->catalog->create($business, $dto), 201);
    }

    #[Route('/{addon}', requirements: ['addon' => '\d+'], methods: ['PUT', 'PATCH'])]
    public function update(int $business, int $addon, #[MapRequestPayload] ServiceAddonRequest $dto): JsonResponse
    {
        return new JsonResponse($this->catalog->update($business, $addon, $dto));
    }

    #[Route('/{addon}', requirements: ['addon' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $addon): Response
    {
        $this->catalog->delete($business, $addon);

        return new Response(null, 204);
    }
}
