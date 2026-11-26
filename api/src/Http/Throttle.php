<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/** Kérés-korlátok (Laravel "throttle:N,1"): IP-nként percenként; túllépésnél 429. */
final class Throttle
{
    public function __construct(
        private readonly RateLimiterFactory $loginLimiter,
        private readonly RateLimiterFactory $registerLimiter,
        private readonly RateLimiterFactory $passwordResetLimiter,
        private readonly RateLimiterFactory $publicLimiter,
        private readonly RateLimiterFactory $publicWriteLimiter,
        private readonly RateLimiterFactory $calendarFeedLimiter,
    ) {
    }

    /** A nyilvános (foglalási oldal) végpontok általános kerete. */
    public function public(Request $request): void
    {
        $this->hit($this->publicLimiter, $request);
    }

    /** Naptár-feed lekérések (IP-nként percenként 30). */
    public function calendarFeed(Request $request): void
    {
        $this->hit($this->calendarFeedLimiter, $request);
    }

    /** Nyilvános írás: foglalás, módosítás, lemondás. */
    public function publicWrite(Request $request): void
    {
        $this->hit($this->publicWriteLimiter, $request);
    }

    public function login(Request $request): void
    {
        $this->hit($this->loginLimiter, $request);
    }

    public function register(Request $request): void
    {
        $this->hit($this->registerLimiter, $request);
    }

    public function passwordReset(Request $request): void
    {
        $this->hit($this->passwordResetLimiter, $request);
    }

    private function hit(RateLimiterFactory $factory, Request $request): void
    {
        $limit = $factory->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            $seconds = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            throw new ApiException(429, 'Túl sok kérés. Próbáld újra később.', [], ['retry_after' => $seconds]);
        }
    }
}
