<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Jelentkezés egy csoportos alkalomra (nyilvános). */
final class PublicGroupBookRequest
{
    public function __construct(
        #[Assert\NotBlank] #[Assert\Length(max: 255)]
        public ?string $customerName = null,
        #[Assert\NotBlank] #[Assert\Email] #[Assert\Length(max: 255)]
        public ?string $customerEmail = null,
        #[Assert\Length(max: 20)] #[Assert\Regex(pattern: '/^[0-9+\-\s()]*$/', message: 'A mező értéke érvénytelen.')]
        public ?string $customerPhone = null,
        #[Assert\Length(max: 1000)]
        public ?string $notes = null,
        #[Assert\Length(max: 20)]
        public ?string $passCode = null,
        public ?bool $marketingConsent = null,
        #[Assert\Length(max: 500)]
        public ?string $embedHost = null,
        #[Assert\Length(max: 10)]
        public ?string $billingPostCode = null,
        #[Assert\Length(max: 100)]
        public ?string $billingCity = null,
        #[Assert\Length(max: 200)]
        public ?string $billingAddress = null,
        #[Assert\Length(max: 20)]
        public ?string $billingTaxNumber = null,
    ) {
    }
}
