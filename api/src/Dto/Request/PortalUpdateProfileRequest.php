<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use Symfony\Component\Validator\Constraints as Assert;

/** Csak a munkatársi profil mezői – név / e-mail / jelszó a /me végpontokon. A telefon és a bemutatkozás JSON null-lal törölhető. */
final class PortalUpdateProfileRequest
{
    public function __construct(
        #[Assert\Length(max: 20, maxMessage: 'A mező mérete legfeljebb {{ limit }} karakter lehet.')]
        public ?string $phone = null,
        public ?string $bio = null,
        #[Assert\NotBlank(message: 'A mező megadása kötelező.')] #[Assert\Regex(pattern: Patterns::COLOR, message: 'A színkód formátuma #rrggbb kell legyen.')]
        public ?string $color = null,
    ) {
    }
}
