<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Állapotváltás: csak a számlázás előtti állapotok között (a „converted” a számlává alakítás eredménye). */
final class QuoteStatusRequest
{
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Choice(choices: ['draft', 'sent', 'accepted'], message: 'A mező értéke érvénytelen.')]
        public ?string $status = null,
    ) {
    }
}
