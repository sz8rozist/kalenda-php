<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Termék létrehozása / módosítása: a név, az ár és a készlet kötelező; a többi mező csak akkor változik, ha a törzsben szerepel (null törli). */
final class ProductSaveRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public ?string $name = null,
        public ?string $description = null,
        #[Assert\Length(max: 100)]
        public ?string $sku = null,
        #[Assert\NotNull]
        #[Assert\PositiveOrZero]
        public ?int $priceHuf = null,
        public ?string $vat = null,
        #[Assert\PositiveOrZero]
        public ?int $costPriceHuf = null,
        public ?int $supplierId = null,
        #[Assert\NotNull]
        #[Assert\PositiveOrZero]
        public ?int $stockQuantity = null,
        #[Assert\Positive]
        #[Assert\LessThanOrEqual(1000000)]
        public ?float $packageSize = null,
        #[Assert\Length(max: 10)]
        public ?string $packageUnit = null,
        #[Assert\PositiveOrZero]
        public ?int $lowStockThreshold = null,
        public ?bool $isActive = null,
    ) {
    }
}
