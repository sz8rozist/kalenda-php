<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Szolgáltatás: létrehozás (POST) és teljes csere (PUT) a "create" csoporttal – ott a név, az időtartam és a szín kötelező;
 * részleges módosításnál (PATCH) minden mező elhagyható. A megadott mezőket a vezérlő a nyers törzsből adja át
 * (a null törölhető mezőknél = törlés, az elmaradt = változatlan).
 */
final class ServiceRequest
{
    public function __construct(
        #[Assert\NotNull(groups: ['create'])] #[Assert\NotBlank(allowNull: true)] #[Assert\Length(max: 255)]
        public ?string $name = null,
        public ?string $description = null,
        #[Assert\NotNull(groups: ['create'])] #[Assert\Range(min: 5, max: 480)]
        public ?int $durationMinutes = null,
        #[Assert\PositiveOrZero]
        public ?int $priceHuf = null,
        #[Assert\Choice(choices: ['none', 'percentage', 'full'], message: 'A mező értéke érvénytelen.')]
        public ?string $depositType = null,
        #[Assert\Range(min: 1, max: 100)]
        public ?int $depositPercentage = null,
        #[Assert\NotNull(groups: ['create'])] #[Assert\Regex(pattern: Patterns::COLOR, message: 'A színkód formátuma #rrggbb kell legyen.')]
        public ?string $color = null,
        #[Assert\Range(min: 0, max: 120)]
        public ?int $bufferTimeBefore = null,
        #[Assert\Range(min: 0, max: 120)]
        public ?int $bufferTimeAfter = null,
        public ?bool $isActive = null,
        public ?bool $isGroup = null,
        public ?bool $isRental = null,
        #[Assert\Range(min: 5, max: 1440)]
        public ?int $maxDurationMinutes = null,
        #[Assert\Range(min: 5, max: 240)]
        public ?int $durationStepMinutes = null,
    ) {
    }
}
