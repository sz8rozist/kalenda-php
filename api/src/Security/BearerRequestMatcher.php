<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcherInterface;

/** A "bearer" tűzfal csak a Bearer-tokenes kérésekre illeszkedik; a többi a cookie-s "main" tűzfalra megy. */
final class BearerRequestMatcher implements RequestMatcherInterface
{
    public function matches(Request $request): bool
    {
        return BearerTokens::from($request) !== null;
    }
}
