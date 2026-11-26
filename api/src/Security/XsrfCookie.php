<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * Double-submit XSRF: az XSRF-TOKEN cookie-t (JS-ből olvasható) a kliens X-XSRF-TOKEN fejlécben küldi vissza.
 * Be- és kilépés után új token kerül kiadásra (a kérésre tett jelzés alapján, ld. CsrfSubscriber).
 */
final class XsrfCookie
{
    public const NAME = 'XSRF-TOKEN';
    public const HEADER = 'X-XSRF-TOKEN';
    /** Request-attribútum: a válaszban új XSRF-cookie kiadása. */
    public const ISSUE = '_kalenda_issue_xsrf';

    public static function make(Request $request): Cookie
    {
        return Cookie::create(self::NAME, bin2hex(random_bytes(20)))
            ->withPath('/')
            ->withHttpOnly(false)
            ->withSecure($request->isSecure())
            ->withSameSite(Cookie::SAMESITE_LAX);
    }
}
