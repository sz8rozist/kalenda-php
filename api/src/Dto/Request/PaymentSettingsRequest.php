<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Online előleg beállításai. A deposit_percentage százalékos előlegnél kötelező (a service ellenőrzi). */
final class PaymentSettingsRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(choices: ['none', 'percentage', 'full'])]
        public ?string $depositType = null,
        #[Assert\Range(min: 1, max: 100)]
        public ?int $depositPercentage = null,
        #[Assert\NotNull]
        #[Assert\Range(min: 0, max: 168)]
        public ?int $refundCutoffHours = null,
    ) {
    }
}
