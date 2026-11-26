<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\PassCreateTypeRequest;
use App\Dto\Request\PassSellRequest;
use App\Passes\PassTypeService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Bérlet- és utalvány-konstrukciók, az eladott példányok listája, pultos eladás. */
#[Route('/api/v1/businesses/{business}', requirements: ['business' => '\d+'])]
final class PassController extends AbstractController
{
    public function __construct(private readonly PassTypeService $service)
    {
    }

    #[Route('/pass-types', methods: ['GET'])]
    public function index(int $business): JsonResponse
    {
        return new JsonResponse($this->service->list($business));
    }

    /** Eladott (kifizetett) bérletek / utalványok, lapozva. */
    #[Route('/passes', methods: ['GET'])]
    public function sold(int $business, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->sold($business, $request->query->getInt('page', 0), $request->query->getInt('size', 20)));
    }

    #[Route('/pass-types', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] PassCreateTypeRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->create($business, $dto), Response::HTTP_CREATED);
    }

    /** Aktiválás / szüneteltetés. A már eladott példányokat nem érinti. */
    #[Route('/pass-types/{passType}/toggle', requirements: ['passType' => '\d+'], methods: ['PATCH'])]
    public function toggle(int $business, int $passType): JsonResponse
    {
        return new JsonResponse($this->service->toggle($business, $passType));
    }

    #[Route('/pass-types/{passType}', requirements: ['passType' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $passType): Response
    {
        $this->service->delete($business, $passType);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/pass-types/{passType}/sell', requirements: ['passType' => '\d+'], methods: ['POST'])]
    public function sell(int $business, int $passType, #[MapRequestPayload] PassSellRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->sell($business, $passType, $dto), Response::HTTP_CREATED);
    }
}
