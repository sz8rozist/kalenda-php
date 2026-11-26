<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Profil módosítása: csak a megadott mezők változnak (megadva nem lehet üres). */
final class UpdateProfileRequest
{
    public function __construct(
        #[Assert\Length(min: 1, max: 255)]
        public ?string $name = null,
        #[Assert\Email] #[Assert\Length(min: 1, max: 255)]
        public ?string $email = null,
    ) {
    }
}
