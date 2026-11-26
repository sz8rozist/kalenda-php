<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\ExpenseSaveRequest;
use App\Expenses\ExpenseService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Kiadások (csomag: expenses; havonta ismétlődőkkel). */
#[Route('/api/v1/businesses/{business}/expenses', requirements: ['business' => '\d+'])]
final class ExpenseController extends AbstractController
{
    public function __construct(private readonly ExpenseService $service)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        $q = $request->query;
        $str = static fn (string $k): ?string => is_string($q->get($k)) ? mb_substr((string) $q->get($k), 0, 100) : null;

        return new JsonResponse($this->service->list($business, $str('category'), $str('vendor'), $str('date_from'), $str('date_to'), $q->getInt('page', 0), $q->getInt('size', 20)));
    }

    #[Route('', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] ExpenseSaveRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->create($business, $dto), Response::HTTP_CREATED);
    }

    #[Route('/export', methods: ['GET'])]
    public function export(int $business): Response
    {
        $file = $this->service->export($business);

        return new Response($file['content'], 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $file['file_name'] . '"',
        ]);
    }

    #[Route('/{expense}', requirements: ['expense' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function update(int $business, int $expense, #[MapRequestPayload] ExpenseSaveRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->update($business, $expense, $dto));
    }

    #[Route('/{expense}', requirements: ['expense' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $expense): Response
    {
        $this->service->delete($business, $expense);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
