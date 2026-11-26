<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Beszerzési rendelés: a sorok (product_id?, description, quantity, unit_cost_huf) tartalmát a service ellenőrzi. */
final class OrderSaveRequest
{
    /** @param list<mixed>|null $items */
    public function __construct(
        #[Assert\NotNull]
        public ?int $supplierId = null,
        public ?\DateTimeImmutable $expectedDate = null,
        #[Assert\Length(max: 2000)]
        public ?string $note = null,
        #[Assert\NotNull]
        #[Assert\Count(min: 1)]
        public ?array $items = null,
    ) {
    }
}
