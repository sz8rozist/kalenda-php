<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class ResetPasswordRequest
{
    public function __construct(
        #[Assert\NotBlank]
        public ?string $token = null,
        #[Assert\NotBlank] #[Assert\Email]
        public ?string $email = null,
        #[Assert\NotBlank] #[Assert\Length(min: 8)]
        #[Assert\EqualTo(propertyPath: 'passwordConfirmation', message: 'A megerősítés nem egyezik.')]
        public ?string $password = null,
        public ?string $passwordConfirmation = null,
    ) {
    }
}
