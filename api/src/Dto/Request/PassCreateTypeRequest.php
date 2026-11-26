<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Új konstrukció. Bérletnél (pass) az alkalmak száma, utalványnál (voucher) az érték kötelező – ezt a service ellenőrzi. */
final class PassCreateTypeRequest
{
    public function __construct(
        #[Assert\NotNull]
        #[Assert\Choice(choices: ['pass', 'voucher'])]
        public ?string $kind = null,
        #[Assert\NotBlank]
        #[Assert\Length(max: 150)]
        public ?string $name = null,
        public ?int $serviceId = null,
        #[Assert\Range(min: 2, max: 100)]
        public ?int $sessionsCount = null,
        #[Assert\Range(min: 500, max: 1000000)]
        public ?int $valueHuf = null,
        #[Assert\NotNull]
        #[Assert\Range(min: 100, max: 1000000)]
        public ?int $priceHuf = null,
        #[Assert\NotNull]
        #[Assert\Range(min: 30, max: 1095)]
        public ?int $validityDays = null,
    ) {
    }
}
