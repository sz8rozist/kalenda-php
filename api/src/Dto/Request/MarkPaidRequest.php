<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Számla kifizetettnek jelölése. */
final class MarkPaidRequest
{
    public function __construct(
        #[Assert\NotNull]
        #[Assert\Choice(choices: ['cash', 'card', 'transfer', 'other'])]
        public ?string $paymentMethod = null,
        #[Assert\NotNull]
        public ?\DateTimeImmutable $paidDate = null,
        public ?bool $recordInRegister = null,
    ) {
    }
}
