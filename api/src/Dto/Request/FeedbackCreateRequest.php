<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Hiba- vagy igénybejelentés. A pageUrl a kliens (web: aktuális oldal, mobil: képernyő neve) – a hibakereséshez. */
final class FeedbackCreateRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'A mező megadása kötelező.')] #[Assert\Choice(choices: ['bug', 'feature'], message: 'A mező értéke érvénytelen.')]
        public ?string $type = null,
        #[Assert\NotBlank(message: 'A mező megadása kötelező.')] #[Assert\Length(max: 150, maxMessage: 'A mező mérete legfeljebb {{ limit }} karakter lehet.')]
        public ?string $subject = null,
        #[Assert\NotBlank(message: 'A mező megadása kötelező.')] #[Assert\Length(max: 3000, maxMessage: 'A mező mérete legfeljebb {{ limit }} karakter lehet.')]
        public ?string $message = null,
        #[Assert\Length(max: 500, maxMessage: 'A mező mérete legfeljebb {{ limit }} karakter lehet.')]
        public ?string $pageUrl = null,
    ) {
    }
}
