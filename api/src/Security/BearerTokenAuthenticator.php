<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

/** "Authorization: Bearer {id}|{token}" – felhasználó-token (Sanctum personal_access_tokens). */
final class BearerTokenAuthenticator extends AbstractAuthenticator
{
    /** A token attribútuma: a használt personal_access_tokens.id (kilépéskor, jelszócserekor kell). */
    public const TOKEN_ID = 'access_token_id';

    public function __construct(
        private readonly AccessTokens $tokens,
        private readonly UserRepository $users,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return BearerTokens::from($request) !== null;
    }

    public function authenticate(Request $request): Passport
    {
        $bearer = BearerTokens::from($request);
        $token = $bearer === null ? null : $this->tokens->find($bearer);
        // Csak felhasználó-token jó a vállalkozói végpontokon (az ügyfél-token másik típus).
        if ($token === null || $token->getTokenableType() !== User::MORPH_TYPE) {
            throw new CustomUserMessageAuthenticationException('Unauthenticated.');
        }

        $user = $this->users->find($token->getTokenableId());
        if ($user === null) {
            throw new CustomUserMessageAuthenticationException('Unauthenticated.');
        }
        $this->tokens->touch($token);

        $passport = new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn () => $user));
        $passport->setAttribute(self::TOKEN_ID, $token->getId());

        return $passport;
    }

    public function createToken(Passport $passport, string $firewallName): TokenInterface
    {
        $user = $passport->getUser();
        $token = new PostAuthenticationToken($user, $firewallName, $user->getRoles());
        $token->setAttribute(self::TOKEN_ID, $passport->getAttribute(self::TOKEN_ID));

        return $token;
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse(['message' => 'Unauthenticated.'], 401);
    }
}
