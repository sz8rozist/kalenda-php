<?php

declare(strict_types=1);

namespace App\Controller;

use App\Passes\PublicPassService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** Bérlet / utalvány megtekintése (a nyomtatható utalvány-oldal is ez). Az online vásárlás a Stripe-fázisban jön. */
#[Route('/api/v1/public')]
final class PublicPassController extends AbstractController
{
    public function __construct(private readonly PublicPassService $service)
    {
    }

    #[Route('/passes/{uuid}', methods: ['GET'])]
    public function show(string $uuid): JsonResponse
    {
        return new JsonResponse($this->service->show($uuid));
    }
}
