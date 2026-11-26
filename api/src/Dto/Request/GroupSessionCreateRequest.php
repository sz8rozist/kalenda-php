<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Csoportos alkalom létrehozása. A repeatWeeks > 0 esetén ugyanezen a napon és időpontban hetente ismétlődő alkalmak is
 * létrejönnek (összesen 1 + repeatWeeks darab).
 */
final class GroupSessionCreateRequest
{
    public function __construct(
        #[Assert\NotNull]
        public ?int $serviceId = null,
        #[Assert\NotNull]
        public ?int $staffId = null,
        #[Assert\NotNull] #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public ?\DateTimeImmutable $date = null,
        #[Assert\NotNull] #[Assert\Regex(pattern: Patterns::TIME_HH_MM, message: 'Az időpont formátuma ÓÓ:PP kell legyen.')]
        public ?string $time = null,
        #[Assert\NotNull] #[Assert\Range(min: 1, max: 500)]
        public ?int $capacity = null,
        #[Assert\PositiveOrZero]
        public ?int $priceHuf = null,
        #[Assert\Length(max: 1000)]
        public ?string $notes = null,
        #[Assert\Range(min: 0, max: 52)]
        public ?int $repeatWeeks = null,
    ) {
    }
}
