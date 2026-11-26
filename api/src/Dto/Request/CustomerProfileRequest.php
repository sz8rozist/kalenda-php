<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * A vállalkozás saját, belső adatai az ügyfélről. Csak a megadott mezők változnak (a vezérlő a nyers törzsből adja át);
 * a szövegek üres értékkel törölhetők. A marketing_consent a papíron / személyesen adott hozzájárulás rögzítésére való.
 */
final class CustomerProfileRequest
{
    public function __construct(
        #[Assert\Length(max: 2000)]
        public ?string $internalNote = null,
        public ?bool $depositExempt = null,
        public ?bool $marketingConsent = null,
        #[Assert\Length(max: 10)]
        public ?string $billingPostCode = null,
        #[Assert\Length(max: 100)]
        public ?string $billingCity = null,
        #[Assert\Length(max: 200)]
        public ?string $billingAddress = null,
        #[Assert\Length(max: 20)]
        public ?string $billingTaxNumber = null,
        #[Assert\Length(max: 255)]
        #[Assert\Email]
        public ?string $billingEmail = null,
    ) {
    }
}
