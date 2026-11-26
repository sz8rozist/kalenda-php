<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

/** Ajánlat létrehozása / módosítása; a tételeket (név, mennyiség, bruttó egységár) a service ellenőrzi. */
final class QuoteRequest
{
    /** @param list<mixed>|null $items */
    public function __construct(
        #[Assert\NotBlank(message: 'A mező megadása kötelező.')] #[Assert\Length(max: 255, maxMessage: 'A mező mérete legfeljebb {{ limit }} karakter lehet.')]
        public ?string $customerName = null,
        #[Assert\Email(message: 'Érvénytelen e-mail cím.')] #[Assert\Length(max: 255, maxMessage: 'A mező mérete legfeljebb {{ limit }} karakter lehet.')]
        public ?string $customerEmail = null,
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Count(min: 1, minMessage: 'A mező megadása kötelező.')]
        public ?array $items = null,
        #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public ?\DateTimeImmutable $validUntil = null,
    ) {
    }
}
