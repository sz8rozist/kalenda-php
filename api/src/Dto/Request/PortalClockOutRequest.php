<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/** Kicsekkolás; a szünet elmaradva a beosztás szüneteiből számolódik. */
final class PortalClockOutRequest
{
    public function __construct(
        #[Assert\Range(min: 0, max: 720, notInRangeMessage: 'Az értéknek {{ min }} és {{ max }} között kell lennie.')]
        public ?int $breakMinutes = null,
    ) {
    }
}
