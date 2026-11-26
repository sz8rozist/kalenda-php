<?php

declare(strict_types=1);

namespace App\Controller;

use App\Business\DashboardService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/businesses/{business}/dashboard', requirements: ['business' => '\d+'], methods: ['GET'])]
final class DashboardController extends AbstractController
{
    public function __invoke(int $business, DashboardService $service): JsonResponse
    {
        return new JsonResponse($service->dashboard($business));
    }
}
