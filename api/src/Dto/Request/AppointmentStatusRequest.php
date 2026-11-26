<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Státuszváltás; lemondáskor a refund (elmaradva igaz) dönti el, visszajár-e az online fizetés. */
final class AppointmentStatusRequest
{
    public function __construct(
        #[Assert\NotNull] #[Assert\Choice(choices: ['pending', 'confirmed', 'cancelled', 'completed', 'no_show'], message: 'A mező értéke érvénytelen.')]
        public ?string $status = null,
        public ?bool $refund = null,
    ) {
    }
}
