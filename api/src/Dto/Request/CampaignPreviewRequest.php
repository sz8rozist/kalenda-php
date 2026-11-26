<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Élő címzett-szám a szegmens-választóhoz. */
final class CampaignPreviewRequest
{
    /** @param array<string, mixed>|null $segment */
    public function __construct(
        #[Assert\NotNull]
        public ?array $segment = null,
    ) {
    }
}
