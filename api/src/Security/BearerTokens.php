<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;

/** Az "Authorization: Bearer …" fejléc tokenje. */
final class BearerTokens
{
    public static function from(Request $request): ?string
    {
        $header = $request->headers->get('Authorization');
        if ($header === null || !str_starts_with(strtolower($header), 'bearer ')) {
            return null;
        }
        $token = trim(substr($header, 7));

        return $token === '' ? null : $token;
    }
}
