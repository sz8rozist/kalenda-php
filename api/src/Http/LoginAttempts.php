<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\RateLimiter\RateLimiterFactory;

/** Sikertelen belépési kísérletek e-mail + IP szerint (Laravel RateLimiter::tooManyAttempts / hit / clear). */
final class LoginAttempts
{
    public function __construct(private readonly RateLimiterFactory $loginAttemptsLimiter)
    {
    }

    public function tooMany(string $key): bool
    {
        return $this->loginAttemptsLimiter->create($key)->consume(0)->getRemainingTokens() <= 0;
    }

    /** Hány másodperc múlva próbálkozhat újra. */
    public function availableIn(string $key): int
    {
        $retryAt = $this->loginAttemptsLimiter->create($key)->consume(0)->getRetryAfter();

        return max(1, $retryAt->getTimestamp() - time());
    }

    public function hit(string $key): void
    {
        $this->loginAttemptsLimiter->create($key)->consume();
    }

    public function clear(string $key): void
    {
        $this->loginAttemptsLimiter->create($key)->reset();
    }
}
