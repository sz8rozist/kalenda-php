<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * CSRF-védelem a webes felület módosító kéréseire (Laravel VerifyCsrfToken / Sanctum): az /api alatti, a felületről
 * érkező (ld. FrontendRequests), nem bearer-tokenes, nem biztonságos metódusú kéréseknél az X-XSRF-TOKEN fejléc
 * egyezzen az XSRF-TOKEN cookie-val, különben 419 – a felület erre új tokent kér és újrapróbál.
 */
final class CsrfSubscriber implements EventSubscriberInterface
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS', 'TRACE'];

    public function __construct(private readonly FrontendRequests $frontend)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', 20],
            KernelEvents::RESPONSE => ['onResponse', 0],
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api')
            || in_array($request->getMethod(), self::SAFE_METHODS, true)
            || BearerTokens::from($request) !== null
            || !$this->frontend->isFrontend($request)) {
            return;
        }

        $cookie = (string) $request->cookies->get(XsrfCookie::NAME, '');
        $header = (string) $request->headers->get(XsrfCookie::HEADER, '');
        if ($cookie === '' || !hash_equals($cookie, $header)) {
            $event->setResponse(new JsonResponse(['message' => 'CSRF token mismatch.'], 419));
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $issue = $request->attributes->get(XsrfCookie::ISSUE) === true;
        // Első kérés a felületről: legyen mit visszaküldenie.
        $missing = str_starts_with($request->getPathInfo(), '/api')
            && !$request->cookies->has(XsrfCookie::NAME)
            && $this->frontend->isFrontend($request);

        if ($issue || $missing) {
            $event->getResponse()->headers->setCookie(XsrfCookie::make($request));
        }
    }
}
