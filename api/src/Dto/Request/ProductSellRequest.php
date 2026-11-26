<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class ProductSellRequest
{
    public function __construct(
        #[Assert\NotNull]
        public ?int $productId = null,
        #[Assert\NotNull]
        #[Assert\GreaterThanOrEqual(1)]
        public ?int $quantity = null,
        #[Assert\Length(max: 255)]
        public ?string $customerName = null,
        #[Assert\Email]
        #[Assert\Length(max: 255)]
        public ?string $customerEmail = null,
        #[Assert\Choice(choices: ['cash', 'card', 'transfer', 'other'])]
        public ?string $paymentMethod = null,
    ) {
    }
}
