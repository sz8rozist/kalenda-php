<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Heti nyitvatartás. */
final class BusinessHoursRequest
{
    /** @param list<BusinessHourRow>|null $hours */
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Valid]
        public ?array $hours = null,
    ) {
    }
}
