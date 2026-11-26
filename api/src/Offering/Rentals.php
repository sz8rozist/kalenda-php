<?php

declare(strict_types=1);

namespace App\Offering;

use App\Http\ApiException;

/**
 * Pálya- / terembérlés szabályai: a választható időtartam (legkisebb, leghosszabb, lépésköz) és az óradíjas ár. A bérlés-szolgáltatás
 * `duration_minutes` értéke a legkisebb időtartam, a `price_huf` az óradíj.
 */
final class Rentals
{
    /** A bérlés alapértelmezett lépésköze percben. */
    public const DEFAULT_STEP = 30;

    private function __construct()
    {
    }

    /** @param array<string, mixed> $service */
    public static function step(array $service): int
    {
        $step = $service['duration_step_minutes'] ?? null;

        return $step === null || (int) $step < 5 ? self::DEFAULT_STEP : (int) $step;
    }

    /** @param array<string, mixed> $service */
    public static function maxMinutes(array $service): int
    {
        $max = $service['max_duration_minutes'] ?? null;

        return $max === null || (int) $max < (int) $service['duration_minutes'] ? (int) $service['duration_minutes'] : (int) $max;
    }

    /**
     * A foglalás tényleges időtartama percben. Bérlésnél a kért időtartam (alapból a legkisebb) – érvényesnek kell lennie: legalább a legkisebb,
     * legfeljebb a leghosszabb, és a legkisebbtől lépésközönként. Más szolgáltatásnál a kért érték nem számít (a szolgáltatás időtartama).
     *
     * @param array<string, mixed> $service
     */
    public static function resolveMinutes(array $service, ?int $requested): int
    {
        if (!$service['is_rental']) {
            return (int) $service['duration_minutes'];
        }

        $min = (int) $service['duration_minutes'];
        $max = self::maxMinutes($service);
        $minutes = $requested ?? $min;
        if ($minutes < $min || $minutes > $max || ($minutes - $min) % self::step($service) !== 0) {
            throw ApiException::field('duration_minutes', sprintf('Érvénytelen időtartam: %d és %d perc között, %d perces lépésekben foglalhatsz.', $min, $max, self::step($service)));
        }

        return $minutes;
    }

    /**
     * A választott időtartam és a szolgáltatás (legkisebb) időtartamának különbsége – a szabad-időpont számítás "extra percei".
     *
     * @param array<string, mixed> $service
     */
    public static function extraMinutes(array $service, int $minutes): int
    {
        return $service['is_rental'] ? $minutes - (int) $service['duration_minutes'] : 0;
    }

    /**
     * A foglalás ára: bérlésnél óradíj × perc / 60 (kerekítve), különben a szolgáltatás ára.
     *
     * @param array<string, mixed> $service
     */
    public static function price(array $service, int $minutes): int
    {
        $base = $service['price_huf'] === null ? 0 : (int) $service['price_huf'];

        return $service['is_rental'] ? (int) round($base * $minutes / 60) : $base;
    }
}
