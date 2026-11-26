<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use App\Validator\Phone;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Az adatlap módosítása: az elmaradt mező változatlan; a törölhető mezők (telefon, cím, város, leírás) JSON null-lal ürítendők.
 * A megadott mezőket a vezérlő a nyers törzsből adja át (a DTO-ból az "elmaradt" és a "null" nem különböztethető meg).
 */
final class UpdateBusinessRequest
{
    public function __construct(
        #[Assert\Length(min: 1, max: 255)]
        public ?string $name = null,
        #[Assert\Email] #[Assert\Length(min: 1, max: 255)]
        public ?string $email = null,
        #[Assert\Length(max: 20)] #[Phone]
        public ?string $phone = null,
        #[Assert\Length(max: 255)]
        public ?string $address = null,
        #[Assert\Length(max: 100)]
        public ?string $city = null,
        #[Assert\Choice(choices: Patterns::TIMEZONES, message: 'A mező értéke érvénytelen.')]
        public ?string $timezone = null,
        public ?string $description = null,
    ) {
    }
}
