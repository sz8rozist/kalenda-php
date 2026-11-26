<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

/** Saját foglalás áthelyezése; a dátum nem lehet múltbeli (a service ellenőrzi). */
final class PortalRescheduleRequest
{
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public ?\DateTimeImmutable $date = null,
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Regex(pattern: Patterns::TIME_HH_MM, message: 'Az időpont formátuma ÓÓ:PP kell legyen.')]
        public ?string $time = null,
    ) {
    }
}
