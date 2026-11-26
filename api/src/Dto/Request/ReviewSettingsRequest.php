<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** A vélemény-gyűjtés beállításai. A googleReviewUrl: elmaradva változatlan, JSON null-lal törölhető (a vezérlő a nyers törzsből adja át). */
final class ReviewSettingsRequest
{
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')]
        public ?bool $reviewsEnabled = null,
        #[Assert\Url(message: 'Érvénytelen URL-cím.', requireTld: true)] #[Assert\Length(max: 500)]
        public ?string $googleReviewUrl = null,
    ) {
    }
}
