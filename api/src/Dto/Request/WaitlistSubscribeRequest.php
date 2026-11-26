<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

/** Feliratkozás a nyilvános oldalról. A preferált nap nem lehet múltbeli (a service ellenőrzi). */
final class WaitlistSubscribeRequest
{
    public function __construct(
        #[Assert\NotNull]
        public ?int $serviceId = null,
        public ?int $staffId = null,
        #[Assert\NotBlank] #[Assert\Length(max: 255)]
        public ?string $customerName = null,
        #[Assert\NotBlank] #[Assert\Email] #[Assert\Length(max: 255)]
        public ?string $customerEmail = null,
        #[Assert\Length(max: 20)]
        public ?string $customerPhone = null,
        #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public ?\DateTimeImmutable $preferredDate = null,
    ) {
    }
}
