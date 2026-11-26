<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Belépés. Webes (stateful) kliensnél a device_name nem kell; mobilnál kötelező (a service ellenőrzi). */
final class LoginRequest
{
    public function __construct(
        #[Assert\NotBlank] #[Assert\Email]
        public ?string $email = null,
        #[Assert\NotBlank]
        public ?string $password = null,
        public ?bool $remember = null,
        #[Assert\Length(max: 255)]
        public ?string $deviceName = null,
    ) {
    }
}
