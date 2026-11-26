<?php

declare(strict_types=1);

namespace App\Controller;

use App\Activity\ActivityLogService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Tevékenységnapló. */
#[Route('/api/v1/businesses/{business}/activity-log', requirements: ['business' => '\d+'])]
final class ActivityLogController extends AbstractController
{
    public function __construct(private readonly ActivityLogService $service)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        $q = $request->query;
        $s = static fn (string $k, int $max): ?string => is_string($q->get($k)) ? mb_substr((string) $q->get($k), 0, $max) : null;

        return new JsonResponse($this->service->list($business, $s('subject_type', 100), $s('actor', 50), $s('search', 100), $s('date_from', 10), $s('date_to', 10), $q->getInt('page', 0), $q->getInt('size', 50)));
    }
}
