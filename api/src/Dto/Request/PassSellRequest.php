<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Pultos eladás. A vevő e-mailje opcionális (hiányában a vállalkozásé). */
final class PassSellRequest
{
    public function __construct(
        #[Assert\Email]
        #[Assert\Length(max: 255)]
        public ?string $purchaserEmail = null,
        #[Assert\Length(max: 150)]
        public ?string $recipientName = null,
        #[Assert\Email]
        #[Assert\Length(max: 255)]
        public ?string $recipientEmail = null,
        #[Assert\Length(max: 150)]
        public ?string $senderName = null,
        #[Assert\Length(max: 500)]
        public ?string $giftMessage = null,
        #[Assert\NotNull]
        #[Assert\Choice(choices: ['cash', 'card', 'transfer', 'other'])]
        public ?string $paymentMethod = null,
    ) {
    }
}
