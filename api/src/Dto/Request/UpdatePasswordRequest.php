<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class UpdatePasswordRequest
{
    public function __construct(
        #[Assert\NotBlank]
        public ?string $currentPassword = null,
        #[Assert\NotBlank] #[Assert\Length(min: 8)]
        #[Assert\EqualTo(propertyPath: 'passwordConfirmation', message: 'A megerősítés nem egyezik.')]
        public ?string $password = null,
        public ?string $passwordConfirmation = null,
    ) {
    }
}
