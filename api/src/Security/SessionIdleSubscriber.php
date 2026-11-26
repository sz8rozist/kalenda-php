<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A session-süti tartós (400 nap), a tényleges érvényesség: SESSION_LIFETIME perc inaktivitás, "emlékezz rám"-mal
 * nincs inaktivitási lejárat. A firewall előtt fut, így a lejárt session-ből nem lesz bejelentkezés.
 */
final class SessionIdleSubscriber implements EventSubscriberInterface
{
    public const LAST_ACTIVITY = 'kalenda.last_activity';
    public const REMEMBER = 'kalenda.remember';

    public function __construct(#[Autowire('%app.session_lifetime_minutes%')] private readonly int $lifetimeMinutes)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 9]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->hasPreviousSession()) {
            return;
        }

        $session = $request->getSession();
        $last = $session->get(self::LAST_ACTIVITY);
        if ($last === null) {
            return;
        }

        $now = time();
        if (!$session->get(self::REMEMBER, false) && $now - (int) $last > $this->lifetimeMinutes * 60) {
            $session->invalidate();

            return;
        }

        // Percenként elég frissíteni (ne írjuk a session-t minden kérésnél).
        if ($now - (int) $last >= 60) {
            $session->set(self::LAST_ACTIVITY, $now);
        }
    }
}
