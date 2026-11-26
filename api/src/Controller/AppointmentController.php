<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\AppointmentService;
use App\Dto\Request\AppointmentCreateRequest;
use App\Dto\Request\AppointmentStatusRequest;
use App\Http\ApiException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Foglalások a vállalkozó felületén (a végpontokhoz a security.yaml bejelentkezést kér). */
#[Route('/api/v1/businesses/{business}', requirements: ['business' => '\d+'])]
final class AppointmentController extends AbstractController
{
    private const STATUSES = ['pending', 'confirmed', 'cancelled', 'completed', 'no_show'];

    public function __construct(private readonly AppointmentService $service)
    {
    }

    /**
     * Szűrhető, lapozott lista a foglalások teljes történetében (táblázat nézet). Szűrők: status, staff_id, service_id,
     * date_from, date_to, search (ügyfél neve / e-mail / telefon); lapozás: page (0-tól), size.
     */
    #[Route('/appointments', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        $q = $request->query;
        $status = $q->get('status');
        if ($status !== null && !in_array($status, self::STATUSES, true)) {
            throw ApiException::field('status', 'A mező értéke érvénytelen.');
        }

        return new JsonResponse($this->service->list($business, [
            'status' => $status,
            'staff_id' => $q->has('staff_id') ? $q->getInt('staff_id') : null,
            'service_id' => $q->has('service_id') ? $q->getInt('service_id') : null,
            'date_from' => self::date($q->get('date_from'), 'date_from'),
            'date_to' => self::date($q->get('date_to'), 'date_to'),
            'search' => $q->has('search') ? mb_substr((string) $q->get('search'), 0, 100) : null,
        ], $q->getInt('page', 0), $q->getInt('size', 20)));
    }

    #[Route('/appointments/{appointment}', requirements: ['appointment' => '\d+'], methods: ['GET'])]
    public function show(int $business, int $appointment): JsonResponse
    {
        return new JsonResponse($this->service->show($business, $appointment));
    }

    #[Route('/appointments', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] AppointmentCreateRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->create($business, $dto), 201);
    }

    #[Route('/appointments/{appointment}/status', requirements: ['appointment' => '\d+'], methods: ['PATCH'])]
    public function updateStatus(int $business, int $appointment, #[MapRequestPayload] AppointmentStatusRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->updateStatus($business, $appointment, $dto));
    }

    /** A foglalás felviteléhez választható meglévő ügyfelek. */
    #[Route('/appointment-customers', methods: ['GET'])]
    public function customers(int $business): JsonResponse
    {
        return new JsonResponse($this->service->customers($business));
    }

    /** A teljes napi rács (foglalás felviteléhez), a foglalt sávokkal is (available: false). */
    #[Route('/available-slots', methods: ['GET'])]
    public function availableSlots(int $business, Request $request): JsonResponse
    {
        $q = $request->query;
        foreach (['service_id', 'staff_id', 'date'] as $required) {
            if (!$q->has($required)) {
                throw ApiException::field($required, 'A mező megadása kötelező.');
            }
        }

        return new JsonResponse($this->service->availableSlots(
            $business,
            $q->getInt('service_id'),
            $q->getInt('staff_id'),
            new \DateTimeImmutable((string) self::date($q->get('date'), 'date')),
            $q->has('duration_minutes') ? $q->getInt('duration_minutes') : null,
        ));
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
