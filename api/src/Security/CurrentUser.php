<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Http\ApiException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** A kérés bejelentkezett felhasználója (web-session vagy bearer token). */
final class CurrentUser
{
    public function __construct(private readonly TokenStorageInterface $tokenStorage)
    {
    }

    public function user(): User
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof User) {
            throw new ApiException(401, 'Unauthenticated.');
        }

        return $user;
    }

    /** A használt bearer token azonosítója; webes session-nél null. */
    public function tokenId(): ?int
    {
        $token = $this->tokenStorage->getToken();
        if ($token === null || !$token->hasAttribute(BearerTokenAuthenticator::TOKEN_ID)) {
            return null;
        }
        $id = $token->getAttribute(BearerTokenAuthenticator::TOKEN_ID);

        return $id === null ? null : (int) $id;
    }
}
