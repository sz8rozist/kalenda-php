<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Munkatárs bér-beállítása: a jutalék-százalékok csak akkor változnak, ha a törzsben szerepelnek (null törli). */
final class StaffPayRequest
{
    public function __construct(
        #[Assert\Choice(choices: ['hourly', 'monthly'])]
        public ?string $payType = null,
        #[Assert\Range(min: 0, max: 100000000)]
        public ?int $payRateHuf = null,
        #[Assert\NotNull]
        #[Assert\Choice(choices: ['clock', 'appointments'])]
        public ?string $hoursSource = null,
        #[Assert\Range(min: 0, max: 100)]
        public ?float $serviceCommissionPercent = null,
        #[Assert\Range(min: 0, max: 100)]
        public ?float $productCommissionPercent = null,
    ) {
    }
}
