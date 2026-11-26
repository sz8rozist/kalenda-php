<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Önálló számla / nyugta kiállítása. Nyugtán a vevő neve nem kötelező (üresen: „Magánszemély”); a tételeket a service ellenőrzi. */
final class StandaloneInvoiceRequest
{
    /** @param list<mixed>|null $items */
    public function __construct(
        #[Assert\Length(max: 255)]
        public ?string $customerName = null,
        #[Assert\Email]
        #[Assert\Length(max: 255)]
        public ?string $customerEmail = null,
        #[Assert\NotNull]
        #[Assert\Count(min: 1)]
        public ?array $items = null,
        #[Assert\Range(min: 0, max: 365)]
        public ?int $dueDays = null,
        public ?bool $alreadyPaid = null,
        #[Assert\Choice(choices: ['cash', 'card', 'transfer', 'other'])]
        public ?string $paymentMethod = null,
    ) {
    }
}
