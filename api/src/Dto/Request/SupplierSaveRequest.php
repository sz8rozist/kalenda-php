<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Beszállító: a név kötelező; a többi mező csak akkor változik, ha a törzsben szerepel (null törli). */
final class SupplierSaveRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public ?string $name = null,
        #[Assert\Length(max: 255)]
        public ?string $contactName = null,
        #[Assert\Email]
        #[Assert\Length(max: 255)]
        public ?string $email = null,
        #[Assert\Length(max: 30)]
        public ?string $phone = null,
        #[Assert\Length(max: 30)]
        public ?string $taxNumber = null,
        #[Assert\Length(max: 2000)]
        public ?string $note = null,
        public ?bool $isActive = null,
    ) {
    }
}
