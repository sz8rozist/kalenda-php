<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Foglaláskor választható kiegészítő. A service_ids legalább egy szolgáltatást tartalmaz. */
final class ServiceAddonRequest
{
    /** @param list<int>|null $serviceIds */
    public function __construct(
        #[Assert\NotBlank] #[Assert\Length(max: 255)]
        public ?string $name = null,
        #[Assert\Length(max: 500)]
        public ?string $description = null,
        #[Assert\NotNull] #[Assert\Range(min: 0, max: 1000000)]
        public ?int $priceHuf = null,
        #[Assert\NotNull] #[Assert\Range(min: 0, max: 480)]
        public ?int $durationMinutes = null,
        public ?bool $isActive = null,
        #[Assert\NotEmpty(message: 'Válassz legalább egy szolgáltatást, amihez a kiegészítő választható.')]
        public ?array $serviceIds = null,
    ) {
    }
}
