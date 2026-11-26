<?php

declare(strict_types=1);

namespace App\Timesheet;

/** A bér- és óraszám-számítás tiszta függvényei (a Java PayrollMath tükre). Az időpontok „Y-m-d H:i:s” helyi szövegek. */
final class PayrollMath
{
    private function __construct()
    {
    }

    /** @param array<string, mixed> $staff */
    public static function commission(array $staff, int $serviceRevenue, int $productRevenue): ?int
    {
        $service = $staff['service_commission_percent'] === null ? null : (float) $staff['service_commission_percent'];
        $product = $staff['product_commission_percent'] === null ? null : (float) $staff['product_commission_percent'];
        if ($service === null && $product === null) {
            return null;
        }

        return (int) round($serviceRevenue * ($service ?? 0) / 100 + $productRevenue * ($product ?? 0) / 100);
    }

    /** @param array<string, mixed> $staff */
    public static function estimatePay(array $staff, int $workedMinutes): ?int
    {
        if (($staff['pay_type'] ?? '') === '' || $staff['pay_rate_huf'] === null) {
            return null;
        }

        return match ($staff['pay_type']) {
            'hourly' => (int) round($workedMinutes / 60 * (int) $staff['pay_rate_huf']),
            'monthly' => (int) $staff['pay_rate_huf'],
            default => null,
        };
    }

    public static function effectiveHourly(?int $pay, int $workedMinutes): ?int
    {
        return $pay !== null && $workedMinutes > 0 ? (int) round($pay / ($workedMinutes / 60)) : null;
    }

    /**
     * A beosztás szerinti (tervezett) percek: munkaidő − szünetek, a zárt napok és a szabadságok nélkül.
     *
     * @param array<string, mixed>       $staff
     * @param list<array<string, mixed>> $hours
     * @param list<array<string, mixed>> $breaks
     * @param list<int>                  $closedWeekdays
     * @param list<array<string, mixed>> $leaves
     */
    public static function plannedMinutes(array $staff, array $hours, array $breaks, string $start, string $end, array $closedWeekdays, array $leaves): int
    {
        $byDay = [];
        foreach ($hours as $h) {
            if (!(bool) $h['is_day_off']) {
                $byDay[(int) $h['day_of_week']] = $h; // az utolsó nyer
            }
        }
        $staffLeaves = array_filter($leaves, static fn (array $l) => $l['staff_id'] === null || (int) $l['staff_id'] === (int) $staff['id']);
        $total = 0;
        for ($day = new \DateTimeImmutable($start), $last = new \DateTimeImmutable($end); $day <= $last; $day = $day->modify('+1 day')) {
            $dow = (int) $day->format('w');
            $dayHours = $byDay[$dow] ?? null;
            if ($dayHours === null || in_array($dow, $closedWeekdays, true)) {
                continue;
            }
            $date = $day->format('Y-m-d');
            foreach ($staffLeaves as $l) {
                if ($date >= $l['date_from'] && $date <= $l['date_to']) {
                    continue 2;
                }
            }
            $minutes = self::between((string) $dayHours['start_at'], (string) $dayHours['end_at']);
            foreach ($breaks as $b) {
                if ((int) $b['day_of_week'] === $dow) {
                    $minutes -= self::between((string) $b['start_at'], (string) $b['end_at']);
                }
            }
            $total += max(0, $minutes);
        }

        return $total;
    }

    /**
     * Az átfedő foglalások összevonása: a munkatárs egyidejű foglalásait nem számoljuk kétszer.
     *
     * @param list<array{starts_at: string, ends_at: string}> $spans
     */
    public static function mergedMinutes(array $spans): int
    {
        usort($spans, static fn (array $a, array $b) => strcmp($a['starts_at'], $b['starts_at']));
        $total = 0;
        $curStart = $curEnd = null;
        foreach ($spans as $a) {
            if ($curEnd !== null && $a['starts_at'] <= $curEnd) {
                if ($a['ends_at'] > $curEnd) {
                    $curEnd = $a['ends_at'];
                }
                continue;
            }
            if ($curStart !== null) {
                $total += self::diff($curStart, $curEnd);
            }
            $curStart = $a['starts_at'];
            $curEnd = $a['ends_at'];
        }
        if ($curStart !== null) {
            $total += self::diff($curStart, $curEnd);
        }

        return $total;
    }

    /** Két helyi időpont különbsége percben. */
    public static function diff(string $from, string $to): int
    {
        // UTC-ként értelmezve: a helyi fali idők különbsége (mint a Java LocalDateTime), az óraátállítás nélkül.
        return (int) round((strtotime($to . ' UTC') - strtotime($from . ' UTC')) / 60);
    }

    private static function between(string $from, string $to): int
    {
        return $to > $from ? (int) round((strtotime("1970-01-01 {$to}") - strtotime("1970-01-01 {$from}")) / 60) : 0;
    }
}
