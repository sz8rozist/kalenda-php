<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Üzemmód: szóló / csapat. */
final class BusinessModeRequest
{
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')]
        public ?bool $isSolo = null,
    ) {
    }
}
