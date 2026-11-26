<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use Symfony\Component\Validator\Constraints as Assert;

/** Egy nap; munkanapon a kezdés és a befejezés kötelező (a service ellenőrzi), a befejezés a kezdés után legyen. */
final class StaffHourRow
{
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Range(min: 0, max: 6)]
        public ?int $dayOfWeek = null,
        public ?bool $isDayOff = null,
        #[Assert\Regex(pattern: Patterns::TIME_HH_MM, message: 'Az időpont formátuma ÓÓ:PP kell legyen.')]
        public ?string $startAt = null,
        #[Assert\Regex(pattern: Patterns::TIME_HH_MM, message: 'Az időpont formátuma ÓÓ:PP kell legyen.')]
        public ?string $endAt = null,
    ) {
    }
}
