<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Csoportos alkalom módosítása: csak a megadott mezők változnak (a vezérlő a nyers törzsből adja át, melyek). Az ár és a
 * megjegyzés null értékkel törölhető. A dátum / idő csak akkor módosítható, ha még nincs jelentkező.
 */
final class GroupSessionUpdateRequest
{
    public function __construct(
        #[Assert\Range(min: 1, max: 500)]
        public ?int $capacity = null,
        #[Assert\PositiveOrZero]
        public ?int $priceHuf = null,
        #[Assert\Length(max: 1000)]
        public ?string $notes = null,
        #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public ?\DateTimeImmutable $date = null,
        #[Assert\Regex(pattern: Patterns::TIME_HH_MM, message: 'Az időpont formátuma ÓÓ:PP kell legyen.')]
        public ?string $time = null,
    ) {
    }
}
