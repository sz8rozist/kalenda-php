<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Bérlet / utalvány kód előzetes ellenőrzése. */
final class PublicCheckPassRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 20)]
        public ?string $code = null,
        #[Assert\NotNull]
        public ?int $serviceId = null,
    ) {
    }
}
