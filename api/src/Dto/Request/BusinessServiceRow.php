<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Egy szolgáltatás a varázslóban. */
final class BusinessServiceRow
{
    public function __construct(
        #[Assert\NotBlank] #[Assert\Length(max: 255)]
        public ?string $name = null,
        #[Assert\NotNull] #[Assert\Range(min: 5, max: 480)]
        public ?int $durationMinutes = null,
        #[Assert\PositiveOrZero]
        public ?int $priceHuf = null,
    ) {
    }
}
