<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** A recept teljes cseréje: sorok (product_id, quantity). */
final class ServiceMaterialsRequest
{
    /** @param list<mixed>|null $materials */
    public function __construct(
        #[Assert\NotNull]
        public ?array $materials = null,
    ) {
    }
}
