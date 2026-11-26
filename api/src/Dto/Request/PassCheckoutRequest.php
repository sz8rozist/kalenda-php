<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Online vásárlás indítása a nyilvános oldalról; az ajándék-mezők opcionálisak. */
final class PassCheckoutRequest
{
    public function __construct(
        #[Assert\NotNull]
        public ?int $passTypeId = null,
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 255)]
        public ?string $email = null,
        #[Assert\Length(max: 150)]
        public ?string $recipientName = null,
        #[Assert\Email]
        #[Assert\Length(max: 255)]
        public ?string $recipientEmail = null,
        #[Assert\Length(max: 150)]
        public ?string $senderName = null,
        #[Assert\Length(max: 500)]
        public ?string $giftMessage = null,
    ) {
    }
}
