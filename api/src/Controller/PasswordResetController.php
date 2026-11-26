<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\PasswordResets;
use App\Dto\Request\ForgotPasswordRequest;
use App\Dto\Request\ResetPasswordRequest;
use App\Http\Throttle;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Elfelejtett jelszó. A levélben lévő link a frontend /reset-password/{token} oldalára mutat, onnan küldi vissza a
 * tokent ide.
 */
#[Route('/api/v1/auth')]
final class PasswordResetController extends AbstractController
{
    public function __construct(private readonly PasswordResets $resets, private readonly Throttle $throttle)
    {
    }

    #[Route('/forgot-password', methods: ['POST'])]
    public function sendLink(#[MapRequestPayload] ForgotPasswordRequest $dto, Request $request): JsonResponse
    {
        $this->throttle->passwordReset($request);

        return new JsonResponse(['message' => $this->resets->forgotPassword($dto)]);
    }

    #[Route('/reset-password', methods: ['POST'])]
    public function reset(#[MapRequestPayload] ResetPasswordRequest $dto, Request $request): JsonResponse
    {
        $this->throttle->passwordReset($request);

        return new JsonResponse(['message' => $this->resets->resetPassword($dto)]);
    }
}
