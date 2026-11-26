<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** A webes felület cookie-s bejelentkezése (a Laravel web guard + session megfelelője) és a kilépés. */
final class WebSession
{
    private const FIREWALL = 'main';

    public function __construct(private readonly TokenStorageInterface $tokenStorage)
    {
    }

    public function signIn(User $user, bool $remember, Request $request): void
    {
        $session = $request->getSession();
        // Session fixation ellen: bejelentkezéskor új session-azonosító.
        $session->migrate(true);

        $token = new UsernamePasswordToken($user, self::FIREWALL, $user->getRoles());
        $this->tokenStorage->setToken($token);
        $session->set('_security_' . self::FIREWALL, serialize($token));
        $session->set(SessionIdleSubscriber::REMEMBER, $remember);
        $session->set(SessionIdleSubscriber::LAST_ACTIVITY, time());

        $request->attributes->set(XsrfCookie::ISSUE, true);
    }

    public function signOut(Request $request): void
    {
        if ($request->hasSession()) {
            $request->getSession()->invalidate();
        }
        $this->tokenStorage->setToken(null);

        $request->attributes->set(XsrfCookie::ISSUE, true);
    }
}
