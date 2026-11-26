<?php

declare(strict_types=1);

namespace App\Validator;

/** Közös minták (a Java `Patterns` tükre). */
final class Patterns
{
    public const TIME_HH_MM = '/^([01]\d|2[0-3]):[0-5]\d$/';
    public const COLOR = '/^#[0-9a-fA-F]{6}$/';
    public const YEAR_MONTH = '/^\d{4}-(0[1-9]|1[0-2])$/';

    /** @var list<string> */
    public const TIMEZONES = ['Europe/Budapest', 'Europe/Prague', 'Europe/Vienna', 'Europe/Zurich', 'Europe/Berlin'];

    private function __construct()
    {
    }
}
