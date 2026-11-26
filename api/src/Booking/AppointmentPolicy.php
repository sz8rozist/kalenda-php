<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\Business;

/**
 * Mit tehet az ügyfél a saját foglalásával (a Laravel Appointment canBeCancelled / canBeModified / customerDeadlineAt).
 * A vállalkozás megadása kötelező (null → alapértékek: 24 óra, áthelyezés engedélyezett).
 */
final class AppointmentPolicy
{
    private function __construct()
    {
    }

    /** @param array<string, mixed> $appointment */
    public static function canBeCancelled(array $appointment, ?Business $business, \DateTimeInterface $now): bool
    {
        return self::isLive($appointment)
            && new \DateTimeImmutable($appointment['starts_at']) > $now
            && !self::isPastCustomerDeadline($appointment, $business, $now);
    }

    /** Csoportos alkalom jelentkezése nem helyezhető át (az alkalom fix időpontú): csak lemondható. @param array<string, mixed> $appointment */
    public static function canBeModified(array $appointment, ?Business $business, \DateTimeInterface $now): bool
    {
        return self::isLive($appointment)
            && (bool) $appointment['reschedulable']
            && new \DateTimeImmutable($appointment['starts_at']) > $now
            && ($business === null || $business->isAllowCustomerReschedule())
            && !self::isPastCustomerDeadline($appointment, $business, $now);
    }

    /** Lejárt-e már az ügyfél-oldali lemondási/módosítási határidő. @param array<string, mixed> $appointment */
    public static function isPastCustomerDeadline(array $appointment, ?Business $business, \DateTimeInterface $now): bool
    {
        $deadline = self::customerDeadlineAt($appointment, $business);

        return $deadline !== null && $now >= $deadline;
    }

    /** A határidő időpontja (null = nincs határidő, a kezdésig lehet). @param array<string, mixed> $appointment */
    public static function customerDeadlineAt(array $appointment, ?Business $business): ?\DateTimeImmutable
    {
        $hours = $business?->getCancellationDeadlineHours() ?? 24;

        return $hours > 0 ? (new \DateTimeImmutable($appointment['starts_at']))->modify("-{$hours} hours") : null;
    }

    /** @param array<string, mixed> $appointment */
    private static function isLive(array $appointment): bool
    {
        return in_array($appointment['status'], ['pending', 'confirmed'], true);
    }
}
