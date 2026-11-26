<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use Symfony\Component\Validator\Constraints as Assert;

/** Egy nap; nyitva tartó napon a nyitás és a zárás is kötelező (a service ellenőrzi), a zárás a nyitás után legyen. */
final class BusinessHourRow
{
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Range(min: 0, max: 6)]
        public ?int $dayOfWeek = null,
        public ?bool $isClosed = null,
        #[Assert\Regex(pattern: Patterns::TIME_HH_MM, message: 'Az időpont formátuma ÓÓ:PP kell legyen.')]
        public ?string $openAt = null,
        #[Assert\Regex(pattern: Patterns::TIME_HH_MM, message: 'Az időpont formátuma ÓÓ:PP kell legyen.')]
        public ?string $closeAt = null,
    ) {
    }
}
