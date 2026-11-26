<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Saját foglalás státuszváltása (a munkatárs általi lemondás = a vállalkozás mondja le: az online fizetés visszajár). */
final class PortalStatusRequest
{
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Choice(choices: ['pending', 'confirmed', 'cancelled', 'completed', 'no_show'], message: 'A mező értéke érvénytelen.')]
        public ?string $status = null,
    ) {
    }
}
