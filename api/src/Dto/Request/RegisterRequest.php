<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class RegisterRequest
{
    public function __construct(
        #[Assert\NotBlank] #[Assert\Length(max: 255)]
        public ?string $name = null,
        #[Assert\NotBlank] #[Assert\Email] #[Assert\Length(max: 255)]
        public ?string $email = null,
        #[Assert\NotBlank] #[Assert\Length(min: 8)]
        #[Assert\EqualTo(propertyPath: 'passwordConfirmation', message: 'A megerősítés nem egyezik.')]
        public ?string $password = null,
        public ?string $passwordConfirmation = null,
        #[Assert\Length(max: 255)]
        public ?string $deviceName = null,
    ) {
    }
}
