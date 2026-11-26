<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\GroupSessionAttendeeRequest;
use App\Dto\Request\GroupSessionCreateRequest;
use App\Dto\Request\GroupSessionUpdateRequest;
use App\GroupSessions\GroupSessionService;
use App\Http\ApiException;
use App\Http\Fields;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Csoportos (férőhelyes) alkalmak a vállalkozó felületén (csomag: group_sessions). */
#[Route('/api/v1/businesses/{business}/group-sessions', requirements: ['business' => '\d+'])]
final class GroupSessionController extends AbstractController
{
    public function __construct(private readonly GroupSessionService $service)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        $q = $request->query;
        $status = $q->get('status');
        if ($status !== null && !in_array($status, ['scheduled', 'cancelled'], true)) {
            throw ApiException::field('status', 'A mező értéke érvénytelen.');
        }

        return new JsonResponse($this->service->list($business, self::date($q->get('from'), 'from'), self::date($q->get('to'), 'to'), $status, $q->getInt('page', 0), $q->getInt('size', 50)));
    }

    #[Route('', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] GroupSessionCreateRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->create($business, $dto), 201);
    }

    #[Route('/{groupSession}', requirements: ['groupSession' => '\d+'], methods: ['GET'])]
    public function show(int $business, int $groupSession): JsonResponse
    {
        return new JsonResponse($this->service->show($business, $groupSession));
    }

    #[Route('/{groupSession}', requirements: ['groupSession' => '\d+'], methods: ['PUT'])]
    public function update(int $business, int $groupSession, #[MapRequestPayload] GroupSessionUpdateRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->update($business, $groupSession, $dto, Fields::present($request)));
    }

    #[Route('/{groupSession}/cancel', requirements: ['groupSession' => '\d+'], methods: ['POST'])]
    public function cancel(int $business, int $groupSession): JsonResponse
    {
        return new JsonResponse($this->service->cancel($business, $groupSession));
    }

    #[Route('/{groupSession}/attendees', requirements: ['groupSession' => '\d+'], methods: ['POST'])]
    public function addAttendee(int $business, int $groupSession, #[MapRequestPayload] GroupSessionAttendeeRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->addAttendee($business, $groupSession, $dto), 201);
    }

    private static function date(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);
        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            throw ApiException::field($field, 'Az érték formátuma érvénytelen.');
        }

        return (string) $value;
    }
}
