<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** A foglalási oldal szövegei: csak a megadott mezők változnak (a vezérlő a nyers törzsből adja át); üres értékkel törölhetők. */
final class BookingPageUpdateRequest
{
    public function __construct(
        #[Assert\Length(max: 5000)]
        public ?string $description = null,
        #[Assert\Length(max: 2000)]
        public ?string $extraInfo = null,
        /** Csoportos alkalmak be-/kikapcsolása (bekapcsoláshoz a csomagnak tartalmaznia kell). */
        public ?bool $groupSessionsEnabled = null,
        /** Pálya- / terembérlés be-/kikapcsolása (bekapcsoláshoz a csomagnak tartalmaznia kell). */
        public ?bool $rentalsEnabled = null,
    ) {
    }
}
