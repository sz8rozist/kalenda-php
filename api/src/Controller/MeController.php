<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\AccountService;
use App\Dto\Request\DeleteAccountRequest;
use App\Dto\Request\UpdatePasswordRequest;
use App\Dto\Request\UpdateProfileRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** A bejelentkezett felhasználó saját fiókja (a végpontokhoz a security.yaml access_control bejelentkezést kér). */
#[Route('/api/v1/me')]
final class MeController extends AbstractController
{
    public function __construct(private readonly AccountService $account)
    {
    }

    #[Route('', methods: ['GET'])]
    public function show(): JsonResponse
    {
        return new JsonResponse($this->account->show());
    }

    #[Route('', methods: ['PATCH'])]
    public function update(#[MapRequestPayload] UpdateProfileRequest $dto): JsonResponse
    {
        return new JsonResponse($this->account->update($dto));
    }

    #[Route('/password', methods: ['PUT'])]
    public function updatePassword(#[MapRequestPayload] UpdatePasswordRequest $dto): Response
    {
        $this->account->updatePassword($dto);

        return new Response(null, 204);
    }

    #[Route('', methods: ['DELETE'])]
    public function destroy(#[MapRequestPayload] DeleteAccountRequest $dto, Request $request): Response
    {
        $this->account->delete($dto, $request);

        return new Response(null, 204);
    }

    #[Route('/registration', methods: ['DELETE'])]
    public function cancelRegistration(Request $request): Response
    {
        $this->account->cancelRegistration($request);

        return new Response(null, 204);
    }
}
