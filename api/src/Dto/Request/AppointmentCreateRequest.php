<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Foglalás felvitele: az ügyfél vagy létező (customerId – akinek már volt itt foglalása), vagy új (név + e-mail
 * kötelező; a service ellenőrzi). A date nem lehet múltbeli (a service ellenőrzi). A sendEmail elmaradva igaz.
 */
final class AppointmentCreateRequest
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
        public ?int $customerId = null,
        #[Assert\Length(max: 255)]
        public ?string $customerName = null,
        #[Assert\Email] #[Assert\Length(max: 255)]
        public ?string $customerEmail = null,
        #[Assert\Length(max: 20)]
        public ?string $customerPhone = null,
        #[Assert\Length(max: 1000)]
        public ?string $notes = null,
        public ?bool $sendEmail = null,
        /** Bérlésnél a foglalás időtartama percben (alapból a szolgáltatás legkisebb időtartama). */
        #[Assert\Range(min: 5, max: 1440)]
        public ?int $durationMinutes = null,
    ) {
    }
}
