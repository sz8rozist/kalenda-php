<?php

declare(strict_types=1);

namespace App\Controller;

use App\Devices\DeviceService;
use App\Dto\Request\DeviceRegisterRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** A mobilalkalmazás push-tokenje (vállalkozó / munkatárs): `/me/devices`. */
#[Route('/api/v1/me/devices')]
final class DeviceController extends AbstractController
{
    public function __construct(private readonly DeviceService $service)
    {
    }

    #[Route('', methods: ['POST'])]
    public function register(#[MapRequestPayload] DeviceRegisterRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->register($dto), 201);
    }

    #[Route('/{id}', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function unregister(int $id): Response
    {
        $this->service->unregister($id);

        return new Response(null, 204);
    }
}
