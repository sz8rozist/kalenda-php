<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** A hűségprogram beállításai (mind kötelező). */
final class LoyaltySettingsRequest
{
    public function __construct(
        #[Assert\NotNull]
        public ?bool $loyaltyEnabled = null,
        #[Assert\NotNull]
        #[Assert\Range(min: 1, max: 1000)]
        public ?int $loyaltyPointsPer1000Huf = null,
        #[Assert\NotNull]
        #[Assert\Range(min: 1, max: 1000000)]
        public ?int $loyaltyRewardPoints = null,
        #[Assert\NotNull]
        #[Assert\Range(min: 1, max: 1000000)]
        public ?int $loyaltyRewardValueHuf = null,
    ) {
    }
}
