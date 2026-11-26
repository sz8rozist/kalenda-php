<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\QuoteRequest;
use App\Dto\Request\QuoteStatusRequest;
use App\Http\ApiException;
use App\Quotes\QuoteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Árajánlatok. Csak HTTP-leképezés: a logika a QuoteService-ben van. */
#[Route('/api/v1/businesses/{business}/quotes', requirements: ['business' => '\d+'])]
final class QuoteController extends AbstractController
{
    public function __construct(private readonly QuoteService $service)
    {
    }

    /** Szűrő: status (draft | sent | accepted | converted). Lapozás: page, size. */
    #[Route('', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        $status = $request->query->get('status');
        if ($status !== null && $status !== '' && !in_array($status, ['draft', 'sent', 'accepted', 'converted'], true)) {
            throw ApiException::field('status', 'A mező értéke érvénytelen.');
        }

        return new JsonResponse($this->service->list($business, $status, $request->query->getInt('page', 0), $request->query->getInt('size', 20)));
    }

    #[Route('', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] QuoteRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->create($business, $dto), Response::HTTP_CREATED);
    }

    #[Route('/{quote}', requirements: ['quote' => '\d+'], methods: ['PUT'])]
    public function update(int $business, int $quote, #[MapRequestPayload] QuoteRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->update($business, $quote, $dto));
    }

    #[Route('/{quote}/status', requirements: ['quote' => '\d+'], methods: ['PATCH'])]
    public function updateStatus(int $business, int $quote, #[MapRequestPayload] QuoteStatusRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->updateStatus($business, $quote, $dto));
    }

    #[Route('/{quote}/convert', requirements: ['quote' => '\d+'], methods: ['POST'])]
    public function convert(int $business, int $quote): JsonResponse
    {
        return new JsonResponse($this->service->convert($business, $quote));
    }

    #[Route('/{quote}', requirements: ['quote' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $quote): Response
    {
        $this->service->delete($business, $quote);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
