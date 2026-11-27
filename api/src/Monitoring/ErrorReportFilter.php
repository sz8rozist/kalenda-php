<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Http\ApiException;
use Sentry\Event;
use Sentry\EventHint;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * A hibajelentő (GlitchTip / Sentry) elé kerülő szűrő: csak a valódi hibák mennek ki. A kliens hibáit (érvénytelen kérés, hiányzó
 * erőforrás, jogosultság, túl sok kérés – 4xx) nem jelentjük, ezek a normál működés részei.
 */
final class ErrorReportFilter
{
    public function __invoke(Event $event, ?EventHint $hint): ?Event
    {
        $e = $hint?->exception;
        if ($e instanceof ApiException && $e->status() < 500) {
            return null;
        }
        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
            return null;
        }
        if ($e instanceof AccessDeniedException || $e instanceof AuthenticationException) {
            return null;
        }

        return $event;
    }
}
