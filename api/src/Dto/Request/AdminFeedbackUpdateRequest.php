<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Bejelentés állapota és válasza; az admin_response elmaradva változatlan, JSON null-lal törölhető. */
final class AdminFeedbackUpdateRequest
{
    public function __construct(
        #[Assert\NotNull(message: 'A mező megadása kötelező.')] #[Assert\Choice(choices: ['new', 'in_progress', 'resolved', 'rejected'], message: 'A mező értéke érvénytelen.')]
        public ?string $status = null,
        #[Assert\Length(max: 3000, maxMessage: 'A mező mérete legfeljebb {{ limit }} karakter lehet.')]
        public ?string $adminResponse = null,
    ) {
    }
}
