<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Nincs bejelentkezve / rossz típusú token → 401 {message: "Unauthenticated."}. A biztonsági réteg csak a hitelesítést
 * vizsgálja; a 403-at (pl. plan_required, nem admin) a vezérlők adják – mint a Java backendnél.
 */
final class JsonEntryPoint implements AuthenticationEntryPointInterface, AccessDeniedHandlerInterface
{
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(['message' => 'Unauthenticated.'], 401);
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): Response
    {
        return new JsonResponse(['message' => 'Unauthenticated.'], 401);
    }
}
