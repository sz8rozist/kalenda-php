<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use Symfony\Component\Validator\Constraints as Assert;

/** Visszatérő heti szünet (pl. ebédszünet). Szóló módban a staffId elhagyható: a tulajdonosé. A végét a service a kezdés utánra ellenőrzi. */
final class BreakRequest
{
    public function __construct(
        public ?int $staffId = null,
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Range(min: 0, max: 6)]
        public ?int $dayOfWeek = null,
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Regex(pattern: Patterns::TIME_HH_MM, message: 'Az időpont formátuma ÓÓ:PP kell legyen.')]
        public ?string $startAt = null,
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Regex(pattern: Patterns::TIME_HH_MM, message: 'Az időpont formátuma ÓÓ:PP kell legyen.')]
        public ?string $endAt = null,
        #[Assert\Length(max: 100)]
        public ?string $label = null,
    ) {
    }
}
