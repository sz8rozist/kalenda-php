<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class RegisterPayAppointmentRequest
{
    public function __construct(
        #[Assert\NotNull]
        #[Assert\Choice(choices: ['cash', 'card', 'transfer', 'other'])]
        public ?string $method = null,
        #[Assert\Range(min: 1)]
        public ?int $amountHuf = null,
    ) {
    }
}
