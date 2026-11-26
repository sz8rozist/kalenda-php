<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\LeaveCreateRequest;
use App\Dto\Request\LeaveRejectRequest;
use App\Staff\Leaves;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Szabadságok / zárvatartások és a munkatársi szabadság-igénylések. */
#[Route('/api/v1/businesses/{business}', requirements: ['business' => '\d+'])]
final class LeaveController extends AbstractController
{
    public function __construct(private readonly Leaves $leaves)
    {
    }

    #[Route('/leaves', methods: ['GET'])]
    public function index(int $business): JsonResponse
    {
        return new JsonResponse($this->leaves->list($business));
    }

    #[Route('/leaves', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] LeaveCreateRequest $dto): JsonResponse
    {
        return new JsonResponse($this->leaves->create($business, $dto), 201);
    }

    #[Route('/leaves/{leave}', requirements: ['leave' => '\d+'], methods: ['DELETE'])]
    public function destroy(int $business, int $leave): Response
    {
        $this->leaves->delete($business, $leave);

        return new Response(null, 204);
    }

    #[Route('/leave-requests', methods: ['GET'])]
    public function requests(int $business, Request $request): JsonResponse
    {
        return new JsonResponse($this->leaves->requests($business, $request->query->get('status')));
    }

    #[Route('/leave-requests/{leaveRequest}/approve', requirements: ['leaveRequest' => '\d+'], methods: ['POST'])]
    public function approve(int $business, int $leaveRequest): JsonResponse
    {
        return new JsonResponse($this->leaves->approve($business, $leaveRequest));
    }

    #[Route('/leave-requests/{leaveRequest}/reject', requirements: ['leaveRequest' => '\d+'], methods: ['POST'])]
    public function reject(int $business, int $leaveRequest, Request $request): JsonResponse
    {
        $body = $request->getContent() === '' ? null : $this->denormalizeReject($request);

        return new JsonResponse($this->leaves->reject($business, $leaveRequest, $body));
    }

    private function denormalizeReject(Request $request): LeaveRejectRequest
    {
        $data = $request->toArray();

        return new LeaveRejectRequest(isset($data['response_note']) ? (string) $data['response_note'] : null);
    }
}
