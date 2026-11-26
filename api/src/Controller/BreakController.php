<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\BreakRequest;
use App\Staff\BreakCatalog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Visszatérő heti szünetek. */
#[Route('/api/v1/businesses/{business}/breaks', requirements: ['business' => '\d+'])]
final class BreakController extends AbstractController
{
    public function __construct(private readonly BreakCatalog $catalog)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business): JsonResponse
    {
        return new JsonResponse($this->catalog->list($business));
    }

    #[Route('', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] BreakRequest $dto): JsonResponse
    {
        return new JsonResponse($this->catalog->create($business, $dto), 201);
    }

    #[Route('/{break}', requirements: ['break' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $break): Response
    {
        $this->catalog->delete($business, $break);

        return new Response(null, 204);
    }
}
