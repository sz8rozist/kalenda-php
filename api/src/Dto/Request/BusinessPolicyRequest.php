<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Lemondási szabályok és no-show védelem. A noShowThreshold: elmaradva változatlan; null (JSON null) = kikapcsolva
 * (a lemondási űrlap csak az első két mezőt küldi) – a vezérlő a nyers törzsből adja át, hogy megadták-e.
 */
final class BusinessPolicyRequest
{
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Range(min: 0, max: 168)]
        public ?int $cancellationDeadlineHours = null,
        #[Assert\NotNull(message: 'A mező megadása kötelező.')]
        public ?bool $allowCustomerReschedule = null,
        #[Assert\Range(min: 1, max: 10)]
        public ?int $noShowThreshold = null,
        #[Assert\Range(min: 10, max: 100)]
        public ?int $noShowDepositPercentage = null,
    ) {
    }
}
