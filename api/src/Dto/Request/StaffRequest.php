<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Munkatárs: létrehozás (POST) és teljes csere (PUT) a "create" csoporttal – ott a név és a szín kötelező; részleges módosításnál
 * (PATCH) minden mező elhagyható. A megadott mezőket a vezérlő a nyers törzsből adja át (null = törlés, elmaradt = változatlan).
 */
final class StaffRequest
{
    public function __construct(
        #[Assert\NotNull(groups: ['create'])] #[Assert\NotBlank(allowNull: true)] #[Assert\Length(max: 255)]
        public ?string $name = null,
        #[Assert\Email] #[Assert\Length(max: 255)]
        public ?string $email = null,
        #[Assert\Length(max: 20)]
        public ?string $phone = null,
        public ?string $bio = null,
        #[Assert\NotNull(groups: ['create'])] #[Assert\Regex(pattern: Patterns::COLOR, message: 'A színkód formátuma #rrggbb kell legyen.')]
        public ?string $color = null,
        public ?bool $isActive = null,
        /** Létrehozáskor: person (alapból) | resource (pálya / terem). */
        #[Assert\Choice(choices: ['person', 'resource'], message: 'A mező értéke érvénytelen.')]
        public ?string $kind = null,
    ) {
    }
}
