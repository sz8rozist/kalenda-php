<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class RegisterCloseRequest
{
    public function __construct(
        #[Assert\NotNull]
        public ?\DateTimeImmutable $date = null,
        #[Assert\NotNull]
        #[Assert\Range(min: 0)]
        public ?int $countedCashHuf = null,
        #[Assert\Length(max: 255)]
        public ?string $note = null,
    ) {
    }
}
