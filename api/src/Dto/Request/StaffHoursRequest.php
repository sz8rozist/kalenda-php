<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** A munkatárs heti munkaideje. */
final class StaffHoursRequest
{
    /** @param list<StaffHourRow>|null $hours */
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Valid]
        public ?array $hours = null,
    ) {
    }
}
