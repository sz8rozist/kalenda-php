<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Validator\Patterns;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Nyilvános foglalás. A date nem lehet múltbeli (a service ellenőrzi). Beágyazott widgetnél az embedHost a gazda-oldal,
 * ahová fizetés után visszatérünk.
 */
final class PublicBookRequest
{
    /** @param list<int>|null $addonIds */
    public function __construct(
        #[Assert\NotNull]
        public ?int $serviceId = null,
        #[Assert\NotNull]
        public ?int $staffId = null,
        #[Assert\NotNull] #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public ?\DateTimeImmutable $date = null,
        #[Assert\NotNull] #[Assert\Regex(pattern: Patterns::TIME_HH_MM, message: 'Az időpont formátuma ÓÓ:PP kell legyen.')]
        public ?string $time = null,
        #[Assert\NotBlank] #[Assert\Length(max: 255)]
        public ?string $customerName = null,
        #[Assert\NotBlank] #[Assert\Email] #[Assert\Length(max: 255)]
        public ?string $customerEmail = null,
        #[Assert\Length(max: 20)] #[Assert\Regex(pattern: '/^[0-9+\-\s()]*$/', message: 'A mező értéke érvénytelen.')]
        public ?string $customerPhone = null,
        #[Assert\Length(max: 1000)]
        public ?string $notes = null,
        #[Assert\Length(max: 20)]
        public ?string $passCode = null,
        public ?bool $marketingConsent = null,
        #[Assert\Count(max: 20, maxMessage: 'A mező mérete legfeljebb {{ limit }} elem lehet.')] #[Assert\All([new Assert\Positive(message: 'Az értéknek legalább 1 kell lennie.')])]
        public ?array $addonIds = null,
        #[Assert\Length(max: 500)]
        public ?string $embedHost = null,
        /** Bérlésnél (pálya / terem) a foglalás időtartama percben; alapból a legkisebb. */
        #[Assert\Range(min: 5, max: 1440)]
        public ?int $durationMinutes = null,
        #[Assert\Length(max: 10)]
        public ?string $billingPostCode = null,
        #[Assert\Length(max: 100)]
        public ?string $billingCity = null,
        #[Assert\Length(max: 200)]
        public ?string $billingAddress = null,
        #[Assert\Length(max: 20)]
        public ?string $billingTaxNumber = null,
    ) {
    }
}
