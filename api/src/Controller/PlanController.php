<?php

declare(strict_types=1);

namespace App\Controller;

use App\Subscription\Plans;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** A csomagok (név, havi ár, limitek és funkciók) – nyilvános: a kezdőoldal árazása innen jön. */
#[Route('/api/v1/plans', methods: ['GET'])]
final class PlanController extends AbstractController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(Plans::catalog());
    }
}
