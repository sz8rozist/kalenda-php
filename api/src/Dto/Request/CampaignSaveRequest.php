<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Kampány létrehozása / módosítása (piszkozatként). A szegmens tartalmát a service ellenőrzi. */
final class CampaignSaveRequest
{
    /** @param array<string, mixed>|null $segment */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public ?string $name = null,
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public ?string $subject = null,
        #[Assert\NotBlank]
        #[Assert\Length(max: 10000)]
        public ?string $body = null,
        #[Assert\NotNull]
        public ?array $segment = null,
    ) {
    }
}
