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
    /** @var array<string, array{name: string, price: int}> */
    private const PLANS = [
        'trial' => ['name' => 'Próbaidő', 'price' => 0],
        'basic' => ['name' => 'Basic', 'price' => 4990],
        'professional' => ['name' => 'Professional', 'price' => 9990],
    ];

    public function __invoke(): JsonResponse
    {
        $out = [];
        foreach (self::PLANS as $key => $plan) {
            $out[$key] = $plan + ['currency' => 'HUF', 'limits' => Plans::limits($key)];
        }

        return new JsonResponse($out);
    }
}
