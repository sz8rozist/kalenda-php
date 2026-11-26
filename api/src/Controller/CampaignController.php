<?php

declare(strict_types=1);

namespace App\Controller;

use App\Campaigns\CampaignService;
use App\Dto\Request\CampaignPreviewRequest;
use App\Dto\Request\CampaignSaveRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Marketing-kampányok (csomag: campaigns): csak a hozzájárulást adott ügyfeleknek, szegmens szerint. */
#[Route('/api/v1/businesses/{business}/campaigns', requirements: ['business' => '\d+'])]
final class CampaignController extends AbstractController
{
    public function __construct(private readonly CampaignService $service)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->list($business, $request->query->getInt('page', 0), $request->query->getInt('size', 20)));
    }

    #[Route('/preview', methods: ['POST'])]
    public function preview(int $business, #[MapRequestPayload] CampaignPreviewRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->preview($business, $dto));
    }

    #[Route('', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] CampaignSaveRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->create($business, $dto), Response::HTTP_CREATED);
    }

    #[Route('/{campaign}', requirements: ['campaign' => '\d+'], methods: ['GET'])]
    public function show(int $business, int $campaign): JsonResponse
    {
        return new JsonResponse($this->service->show($business, $campaign));
    }

    #[Route('/{campaign}', requirements: ['campaign' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function update(int $business, int $campaign, #[MapRequestPayload] CampaignSaveRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->update($business, $campaign, $dto));
    }

    #[Route('/{campaign}', requirements: ['campaign' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $campaign): Response
    {
        $this->service->delete($business, $campaign);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/{campaign}/test', requirements: ['campaign' => '\d+'], methods: ['POST'])]
    public function sendTest(int $business, int $campaign): JsonResponse
    {
        return new JsonResponse($this->service->sendTest($business, $campaign));
    }

    #[Route('/{campaign}/send', requirements: ['campaign' => '\d+'], methods: ['POST'])]
    public function send(int $business, int $campaign): JsonResponse
    {
        return new JsonResponse($this->service->send($business, $campaign));
    }
}
