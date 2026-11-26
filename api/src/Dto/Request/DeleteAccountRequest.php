<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

final class DeleteAccountRequest
{
    public function __construct(
        #[Assert\NotBlank]
        public ?string $password = null,
    ) {
    }
}
