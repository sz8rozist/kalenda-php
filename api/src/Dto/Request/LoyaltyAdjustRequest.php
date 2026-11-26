<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Pontkorrekció (a nulla nem érvényes – a service ellenőrzi). */
final class LoyaltyAdjustRequest
{
    public function __construct(
        #[Assert\NotNull]
        #[Assert\Range(min: -100000, max: 100000)]
        public ?int $points = null,
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public ?string $note = null,
    ) {
    }
}
