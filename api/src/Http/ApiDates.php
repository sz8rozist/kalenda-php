<?php

declare(strict_types=1);

namespace App\Http;

/**
 * A Laravel API két dátum-formája – mezőnként azt kell használni, amit a Laravel-válasz adott:
 * utc(): created_at, email_verified_at… (UTC, mikroszekundummal, "Z"-vel);
 * local(): helyi falióra-idő "Z" nélkül (foglalások, műszakok…).
 * A séma időpontjai helyi (Europe/Budapest) falióra-idők – a PHP alapértelmezett időzónája is az.
 */
final class ApiDates
{
    public static function utc(?\DateTimeInterface $local): ?string
    {
        if ($local === null) {
            return null;
        }

        return \DateTimeImmutable::createFromInterface($local)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.u\Z');
    }

    public static function local(?\DateTimeInterface $local): ?string
    {
        return $local?->format('Y-m-d\TH:i:s');
    }
}
