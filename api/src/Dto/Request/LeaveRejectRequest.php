<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Igénylés elutasítása. */
final class LeaveRejectRequest
{
    public function __construct(
        #[Assert\Length(max: 255)]
        public ?string $responseNote = null,
    ) {
    }
}
