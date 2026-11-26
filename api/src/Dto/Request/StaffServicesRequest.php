<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** A munkatárs által végzett szolgáltatások (teljes csere). */
final class StaffServicesRequest
{
    /** @param list<int>|null $serviceIds */
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')]
        #[Assert\All([new Assert\NotNull(message: 'A mező megadása kötelező.'), new Assert\Positive(message: 'Az értéknek legalább 1 kell lennie.')])]
        public ?array $serviceIds = null,
    ) {
    }
}
