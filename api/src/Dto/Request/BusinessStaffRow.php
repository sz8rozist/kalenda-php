<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Csapat módban opcionális – induláshoz elég a tulajdonos. */
final class BusinessStaffRow
{
    public function __construct(
        #[Assert\NotBlank] #[Assert\Length(max: 255)]
        public ?string $name = null,
        #[Assert\Email] #[Assert\Length(max: 255)]
        public ?string $email = null,
    ) {
    }
}
