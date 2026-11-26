<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\StaffPayRequest;
use App\Dto\Request\TimeEntrySaveRequest;
use App\Http\ApiException;
use App\Http\Fields;
use App\Timesheet\TimesheetService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Munkaidő és bér (csomag: timesheet). */
#[Route('/api/v1/businesses/{business}', requirements: ['business' => '\d+'])]
final class TimesheetController extends AbstractController
{
    public function __construct(private readonly TimesheetService $service)
    {
    }

    /** ?month=ÉÉÉÉ-HH (alapértelmezés: aktuális), ?staff_id= a bejegyzés-lista szűrője. */
    #[Route('/timesheet', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        $q = $request->query;

        return new JsonResponse($this->service->list(
            $business,
            is_string($q->get('month')) ? $q->get('month') : null,
            $q->has('staff_id') ? $q->getInt('staff_id') : null,
            $q->getInt('page', 0),
            $q->getInt('size', 30),
        ));
    }

    #[Route('/staff/{staff}/clock-in', requirements: ['staff' => '\d+'], methods: ['POST'])]
    public function clockIn(int $business, int $staff): JsonResponse
    {
        return new JsonResponse($this->service->clockIn($business, $staff), Response::HTTP_CREATED);
    }

    #[Route('/staff/{staff}/clock-out', requirements: ['staff' => '\d+'], methods: ['POST'])]
    public function clockOut(int $business, int $staff, Request $request): JsonResponse
    {
        $body = $request->getContent() === '' ? [] : $request->toArray();
        $break = $body['break_minutes'] ?? null;
        if ($break !== null && (!is_int($break) || $break < 0 || $break > 720)) {
            throw ApiException::field('break_minutes', 'Az értéknek 0 és 720 között kell lennie.');
        }

        return new JsonResponse($this->service->clockOut($business, $staff, $break));
    }

    #[Route('/time-entries', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] TimeEntrySaveRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->save($business, null, $dto), Response::HTTP_CREATED);
    }

    #[Route('/time-entries/{entry}', requirements: ['entry' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function update(int $business, int $entry, #[MapRequestPayload] TimeEntrySaveRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->save($business, $entry, $dto));
    }

    #[Route('/time-entries/{entry}', requirements: ['entry' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $entry): Response
    {
        $this->service->delete($business, $entry);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/staff/{staff}/pay', requirements: ['staff' => '\d+'], methods: ['GET'])]
    public function pay(int $business, int $staff): JsonResponse
    {
        return new JsonResponse($this->service->pay($business, $staff));
    }

    #[Route('/staff/{staff}/pay', requirements: ['staff' => '\d+'], methods: ['PUT'])]
    public function updatePay(int $business, int $staff, #[MapRequestPayload] StaffPayRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->updatePay($business, $staff, $dto, Fields::present($request)));
    }

    #[Route('/timesheet/export', methods: ['GET'])]
    public function export(int $business, Request $request): Response
    {
        $file = $this->service->export($business, is_string($request->query->get('month')) ? $request->query->get('month') : null);

        return new Response($file['content'], 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $file['file_name'] . '"',
        ]);
    }

    #[Route('/timesheet/book-expenses', methods: ['POST'])]
    public function bookExpenses(int $business, Request $request): JsonResponse
    {
        $body = $request->getContent() === '' ? [] : $request->toArray();

        return new JsonResponse($this->service->bookExpenses($business, is_string($body['month'] ?? null) ? $body['month'] : null));
    }

    #[Route('/timesheet/close', methods: ['POST'])]
    public function close(int $business, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->close($business, $this->month($request)), Response::HTTP_CREATED);
    }

    #[Route('/timesheet/reopen', methods: ['POST'])]
    public function reopen(int $business, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->reopen($business, $this->month($request)));
    }

    private function month(Request $request): string
    {
        $month = $request->getContent() === '' ? null : ($request->toArray()['month'] ?? null);
        if (!is_string($month) || $month === '') {
            throw ApiException::field('month', 'A mező megadása kötelező.');
        }

        return $month;
    }
}
