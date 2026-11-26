<?php

declare(strict_types=1);

namespace App\Mail;

/**
 * A levélsablonok magyar formázásai (a Blade-sablonok format / translatedFormat / number_format hívásai). A napnevek
 * beégetve: a konténerben nem biztos, hogy van ICU-locale.
 */
final class EmailFormat
{
    private const DAY_NAMES = ['vasárnap', 'hétfő', 'kedd', 'szerda', 'csütörtök', 'péntek', 'szombat'];

    private function __construct()
    {
    }

    /** format('Y. m. d. H:i') → "2026. 10. 05. 14:30". */
    public static function dateTime(\DateTimeInterface $value): string
    {
        return $value->format('Y. m. d. H:i');
    }

    /** translatedFormat('Y. m. d. (l) H:i') → "2026. 10. 05. (hétfő) 14:30". */
    public static function dateTimeWithDay(\DateTimeInterface $value): string
    {
        return $value->format('Y. m. d.') . ' (' . self::DAY_NAMES[(int) $value->format('w')] . ') ' . $value->format('H:i');
    }

    /** number_format($n, 0, ',', ' ') → "12 500". */
    public static function number(int $value): string
    {
        return number_format($value, 0, ',', ' ');
    }
}
