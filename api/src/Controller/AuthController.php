<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\AuthService;
use App\Dto\Request\LoginRequest;
use App\Dto\Request\RegisterRequest;
use App\Http\Throttle;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Belépés, regisztráció, kilépés. Webes kliensnél előbb GET /sanctum/csrf-cookie, utána cookie-s bejelentkezés;
 * mobilnál a device_name-re bearer token jön a válaszban.
 */
#[Route('/api/v1/auth')]
final class AuthController extends AbstractController
{
    public function __construct(private readonly AuthService $auth, private readonly Throttle $throttle)
    {
    }

    #[Route('/login', methods: ['POST'])]
    public function login(#[MapRequestPayload] LoginRequest $dto, Request $request): JsonResponse
    {
        $this->throttle->login($request);

        return new JsonResponse($this->auth->login($dto, $request));
    }

    #[Route('/register', methods: ['POST'])]
    public function register(#[MapRequestPayload] RegisterRequest $dto, Request $request): JsonResponse
    {
        $this->throttle->register($request);

        return new JsonResponse($this->auth->register($dto, $request), 201);
    }

    #[Route('/logout', methods: ['POST'])]
    public function logout(Request $request): Response
    {
        $this->auth->logout($request);

        return new Response(null, 204);
    }
}
