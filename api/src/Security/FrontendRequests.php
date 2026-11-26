<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * A webes felületről érkezik-e a kérés (Sanctum "stateful" kérés) – csak ezek használhatnak cookie-s
 * bejelentkezést, és ezeknél kötelező az XSRF-védelem. Ugyanaz a logika, mint a Sanctum
 * EnsureFrontendRequestsAreStateful::fromFrontend: a Referer (vagy Origin) hostja[:port]-ja szerepel-e a listában.
 */
final class FrontendRequests
{
    private const DEFAULT_DOMAINS = 'localhost,localhost:3000,localhost:4200,localhost:5173,127.0.0.1,127.0.0.1:8000,::1';

    /** @var list<string> */
    private array $patterns = [];

    public function __construct(
        #[Autowire('%app.stateful_domains%')] string $statefulDomains,
        #[Autowire('%app.frontend_url%')] string $frontendUrl,
        #[Autowire('%env(DEFAULT_URI)%')] string $appUrl,
    ) {
        $domains = trim($statefulDomains) !== ''
            ? explode(',', $statefulDomains)
            : [...explode(',', self::DEFAULT_DOMAINS), self::hostWithPort($appUrl), self::hostWithPort($frontendUrl)];

        foreach (array_unique(array_filter(array_map(static fn (?string $d) => trim((string) $d), $domains))) as $domain) {
            $this->patterns[] = '#^' . str_replace('\*', '.*', preg_quote($domain . '/', '#')) . '.*$#s';
        }
    }

    public function isFrontend(Request $request): bool
    {
        $source = $request->headers->get('Referer') ?: $request->headers->get('Origin');
        if ($source === null || $source === '') {
            return false;
        }

        $domain = preg_replace('#^https?://#', '', $source) ?? $source;
        if (!str_ends_with($domain, '/')) {
            $domain .= '/';
        }

        foreach ($this->patterns as $pattern) {
            if (preg_match($pattern, $domain) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function hostWithPort(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host'])) {
            return null;
        }

        return isset($parts['port']) ? $parts['host'] . ':' . $parts['port'] : $parts['host'];
    }
}
