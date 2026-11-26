<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Új szabadság / zárvatartás. A staffId null = az egész vállalkozás zárva. A cancelAffected: az érintett
 * foglalások automatikus lemondása; ha false, a foglalásokról a tulajdonos dönt. A dátumokat a service ellenőrzi
 * (a kezdés nem múltbeli, a vége nem előbb, mint a kezdés).
 */
final class LeaveCreateRequest
{
    public function __construct(
        public ?int $staffId = null,
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public ?\DateTimeImmutable $dateFrom = null,
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public ?\DateTimeImmutable $dateTo = null,
        #[Assert\Length(max: 150)]
        public ?string $reason = null,
        public ?bool $cancelAffected = null,
    ) {
    }
}
