<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Kiadás létrehozása / módosítása (a bizonylatkép feltöltése a képtár-fázisban jön). */
final class ExpenseSaveRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        public ?string $category = null,
        #[Assert\NotNull]
        #[Assert\Range(min: 1)]
        public ?int $amountHuf = null,
        #[Assert\NotNull]
        public ?\DateTimeImmutable $expenseDate = null,
        #[Assert\Length(max: 255)]
        public ?string $vendor = null,
        public ?bool $isRecurring = null,
    ) {
    }
}
