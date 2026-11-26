<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\PortalClockOutRequest;
use App\Dto\Request\PortalLeaveRequestCreateRequest;
use App\Dto\Request\PortalRescheduleRequest;
use App\Dto\Request\PortalStatusRequest;
use App\Dto\Request\PortalUpdateProfileRequest;
use App\Http\ApiException;
use App\Http\Fields;
use App\StaffPortal\StaffPortalService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Munkatársi portál: az alkalmazotti fiók csak a saját foglalásait, szabadságait és munkaidejét látja / kezeli. */
#[Route('/api/v1/staff-portal')]
final class StaffPortalController extends AbstractController
{
    public function __construct(private readonly StaffPortalService $service)
    {
    }

    #[Route('/dashboard', methods: ['GET'])]
    public function dashboard(): JsonResponse
    {
        return new JsonResponse($this->service->dashboard());
    }

    #[Route('/calendar', methods: ['GET'])]
    public function calendar(Request $request): JsonResponse
    {
        $range = [];
        foreach (['from', 'to'] as $field) {
            $value = $request->query->get($field);
            if ($value === null) {
                throw ApiException::field($field, 'A mező megadása kötelező.');
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);
            if ($date === false || $date->format('Y-m-d') !== $value) {
                throw ApiException::field($field, 'Az érték formátuma érvénytelen.');
            }
            $range[$field] = $date;
        }

        return new JsonResponse($this->service->calendar($range['from'], $range['to']));
    }

    #[Route('/appointments/{appointment}/status', requirements: ['appointment' => '\d+'], methods: ['PATCH'])]
    public function status(int $appointment, #[MapRequestPayload] PortalStatusRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->updateAppointmentStatus($appointment, $dto));
    }

    #[Route('/appointments/{appointment}/reschedule-slots', requirements: ['appointment' => '\d+'], methods: ['GET'])]
    public function rescheduleSlots(int $appointment, Request $request): JsonResponse
    {
        $value = (string) $request->query->get('date', '');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw ApiException::field('date', $value === '' ? 'A mező megadása kötelező.' : 'Az érték formátuma érvénytelen.');
        }

        return new JsonResponse($this->service->rescheduleSlots($appointment, $date));
    }

    #[Route('/appointments/{appointment}/reschedule', requirements: ['appointment' => '\d+'], methods: ['PATCH'])]
    public function reschedule(int $appointment, #[MapRequestPayload] PortalRescheduleRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->reschedule($appointment, $dto));
    }

    #[Route('/leave-requests', methods: ['GET'])]
    public function leaveRequests(): JsonResponse
    {
        return new JsonResponse($this->service->leaveRequests());
    }

    #[Route('/leave-requests', methods: ['POST'])]
    public function storeLeaveRequest(#[MapRequestPayload] PortalLeaveRequestCreateRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->storeLeaveRequest($dto), 201);
    }

    #[Route('/leave-requests/{leaveRequest}/cancel', requirements: ['leaveRequest' => '\d+'], methods: ['POST'])]
    public function cancelLeaveRequest(int $leaveRequest): JsonResponse
    {
        return new JsonResponse($this->service->cancelLeaveRequest($leaveRequest));
    }

    #[Route('/timesheet', methods: ['GET'])]
    public function timesheet(Request $request): JsonResponse
    {
        return new JsonResponse($this->service->timesheet($request->query->get('month')));
    }

    #[Route('/timesheet/clock-in', methods: ['POST'])]
    public function clockIn(): JsonResponse
    {
        return new JsonResponse($this->service->clockIn());
    }

    #[Route('/timesheet/clock-out', methods: ['POST'])]
    public function clockOut(Request $request): JsonResponse
    {
        $body = null;
        if ($request->getContent() !== '') {
            $raw = $request->toArray();
            $break = $raw['break_minutes'] ?? null;
            if ($break !== null && (!is_int($break) || $break < 0 || $break > 720)) {
                throw ApiException::field('break_minutes', 'Az értéknek 0 és 720 között kell lennie.');
            }
            $body = new PortalClockOutRequest($break);
        }

        return new JsonResponse($this->service->clockOut($body));
    }

    #[Route('/profile', methods: ['GET'])]
    public function profile(): JsonResponse
    {
        return new JsonResponse($this->service->profile());
    }

    #[Route('/profile/calendar-token', methods: ['POST'])]
    public function regenerateCalendarToken(): JsonResponse
    {
        return new JsonResponse($this->service->regenerateCalendarToken());
    }

    #[Route('/profile', methods: ['PATCH'])]
    public function updateProfile(#[MapRequestPayload] PortalUpdateProfileRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->updateProfile($dto, Fields::present($request)));
    }
}
