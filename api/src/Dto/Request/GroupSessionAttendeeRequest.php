<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Jelentkező felvétele a vállalkozó által (a foglalás rögtön megerősített). */
final class GroupSessionAttendeeRequest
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
        /** Kapjon-e visszaigazoló levelet az ügyfél (alapból igen). */
        public ?bool $notifyCustomer = null,
    ) {
    }
}
