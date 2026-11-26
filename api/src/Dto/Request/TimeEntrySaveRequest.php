<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Műszak rögzítése / módosítása (a helyi időket „ÉÉÉÉ-HH-NNTÓÓ:PP” formában várja). */
final class TimeEntrySaveRequest
{
    public function __construct(
        #[Assert\NotNull]
        public ?int $staffId = null,
        #[Assert\NotNull]
        public ?\DateTimeImmutable $clockInAt = null,
        #[Assert\NotNull]
        public ?\DateTimeImmutable $clockOutAt = null,
        #[Assert\Range(min: 0, max: 720)]
        public ?int $breakMinutes = null,
        #[Assert\Length(max: 255)]
        public ?string $note = null,
    ) {
    }
}
