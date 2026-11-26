<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Értékelés beküldése a levélben kapott linkről. */
final class ReviewSubmitRequest
{
    public function __construct(
        #[Assert\NotNull] #[Assert\Range(min: 1, max: 5)]
        public ?int $rating = null,
        #[Assert\Length(max: 2000)]
        public ?string $feedback = null,
    ) {
    }
}
