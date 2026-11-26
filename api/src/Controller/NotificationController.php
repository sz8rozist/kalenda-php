<?php

declare(strict_types=1);

namespace App\Controller;

use App\Business\NotificationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Alkalmazáson belüli értesítések. */
#[Route('/api/v1/businesses/{business}/notifications', requirements: ['business' => '\d+'])]
final class NotificationController extends AbstractController
{
    public function __construct(private readonly NotificationService $service)
    {
    }

    #[Route('', methods: ['GET'])]
    public function index(int $business): JsonResponse
    {
        return new JsonResponse($this->service->list($business));
    }

    #[Route('/read-all', methods: ['POST'])]
    public function markAllRead(int $business): Response
    {
        $this->service->markAllRead($business);

        return new Response(null, 204);
    }
}
