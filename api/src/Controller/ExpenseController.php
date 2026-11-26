<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\ExpenseSaveRequest;
use App\Expenses\ExpenseService;
use App\Http\ApiException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Kiadások (csomag: expenses; havonta ismétlődőkkel). */
#[Route('/api/v1/businesses/{business}/expenses', requirements: ['business' => '\d+'])]
final class ExpenseController extends AbstractController
{
    public function __construct(private readonly ExpenseService $service, private readonly ValidatorInterface $validator)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        $q = $request->query;
        $str = static fn (string $k): ?string => is_string($q->get($k)) ? mb_substr((string) $q->get($k), 0, 100) : null;

        return new JsonResponse($this->service->list($business, $str('category'), $str('vendor'), $str('date_from'), $str('date_to'), $q->getInt('page', 0), $q->getInt('size', 20)));
    }

    /**
     * Létrehozás JSON-ként, vagy multipart-ként, ha a bizonylatkép is jön (`receipt`). A két alakot egy útvonal fogadja, ezért a
     * törzset itt olvassuk ki és validáljuk (a form-mezők szövegek: a szám és a dátum átalakítása a vezérlő dolga).
     */
    #[Route('', methods: ['POST'])]
    public function store(int $business, Request $request): JsonResponse
    {
        $data = $request->getContentTypeFormat() === 'json' ? $request->toArray() : $request->request->all();
        $amount = $data['amount_huf'] ?? null;
        $date = is_string($data['expense_date'] ?? null) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $data['expense_date']) : false;
        $recurring = $data['is_recurring'] ?? null;
        $dto = new ExpenseSaveRequest(
            is_string($data['category'] ?? null) ? $data['category'] : null,
            is_numeric($amount) ? (int) $amount : null,
            $date === false ? null : $date,
            is_string($data['vendor'] ?? null) ? $data['vendor'] : null,
            $recurring === null ? null : filter_var($recurring, FILTER_VALIDATE_BOOLEAN),
        );
        $violations = $this->validator->validate($dto);
        if (count($violations) > 0) {
            throw new ValidationFailedException($dto, $violations);
        }

        return new JsonResponse($this->service->create($business, $dto, $request->files->get('receipt')), Response::HTTP_CREATED);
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

    // ─── Bizonylatkép ────────────────────────────────────────

    /** Feltöltés / csere (multipart POST). */
    #[Route('/{expense}/receipt', requirements: ['expense' => '\d+'], methods: ['POST'])]
    public function uploadReceipt(int $business, int $expense, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->uploadReceipt($business, $expense, $request->files->get('receipt')));
    }

    #[Route('/{expense}/receipt', requirements: ['expense' => '\d+'], methods: ['GET'])]
    public function receipt(int $business, int $expense): BinaryFileResponse
    {
        $file = $this->service->receipt($business, $expense);
        $response = new BinaryFileResponse($file['path']);
        $response->headers->set('Content-Type', $file['content_type']);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    #[Route('/{expense}/receipt', requirements: ['expense' => '\d+'], methods: ['DELETE'])]
    public function deleteReceipt(int $business, int $expense): JsonResponse
    {
        return new JsonResponse($this->service->deleteReceipt($business, $expense));
    }

    #[Route('/{expense}', requirements: ['expense' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $expense): Response
    {
        $this->service->delete($business, $expense);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
