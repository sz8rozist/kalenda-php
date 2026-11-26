<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

/** Szabadság-igénylés. A kezdő nap nem múltbeli, a vége nem előbb, mint a kezdés (a service ellenőrzi). */
final class PortalLeaveRequestCreateRequest
{
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public ?\DateTimeImmutable $dateFrom = null,
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public ?\DateTimeImmutable $dateTo = null,
        #[Assert\Length(max: 150, maxMessage: 'A mező mérete legfeljebb {{ limit }} karakter lehet.')]
        public ?string $reason = null,
    ) {
    }
}
