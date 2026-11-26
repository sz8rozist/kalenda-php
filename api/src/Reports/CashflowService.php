<?php

declare(strict_types=1);

namespace App\Reports;

use App\Entity\Business;
use App\Subscription\Plans;
use App\Timesheet\TimesheetService;
use Psr\Clock\ClockInterface;

/**
 * Mini-ERP: cash-flow előrejelzés a folyó hónap hátralévő részére és a következő hónapokra. Minden sor becslés: befolyó pénz =
 * lefoglalt időpontok helyszínen fizetendő része × megjelenési arány; várható szolgáltatás-bevétel (legalább a lefoglalt érték,
 * vagy az elmúlt 3 hónap időarányos átlaga); esedékes számlák; termék- és bérlet-eladás átlag. Kiadás = ismétlődő kiadások;
 * egyéb kiadások átlaga; bér a beosztásból; leadott beszerzések.
 */
final class CashflowService
{
    private const HISTORY_MONTHS = 3;

    public function __construct(
        private readonly ReportsRepository $repo,
        private readonly Plans $plans,
        private readonly TimesheetService $timesheet,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, mixed> */
    public function forecast(Business $business, int $months = 3): array
    {
        $id = (int) $business->getId();
        $history = $this->history($id);
        $showRate = $this->showRate($id);
        $today = $this->clock->now()->setTime(0, 0);
        $periods = [];

        for ($i = 0; $i < $months; ++$i) {
            $monthStart = $today->modify('first day of this month')->modify("+{$i} months");
            $start = $i === 0 ? $today : $monthStart;
            $end = $monthStart->modify('last day of this month');
            $daysInMonth = (int) $monthStart->format('t');
            $share = ((int) round(($end->getTimestamp() - $start->getTimestamp()) / 86400) + 1) / $daysInMonth;

            $booked = $this->bookedIncome($id, $start, $end);
            $bookedExpected = (int) round($booked * $showRate);
            $historicServices = (int) round($history['services'] * $share);
            $serviceIncome = max($bookedExpected, $historicServices);
            $receivables = $this->repo->receivablesDue($id, $start->format('Y-m-d'), $end->format('Y-m-d'), $i === 0);
            $products = (int) round($history['products'] * $share);
            $passIncome = (int) round($history['passes'] * $share);
            $recurring = $this->recurring($id, $start, $end);
            $otherExpenses = (int) round($history['other_expenses'] * $share);
            $payroll = !$business->isSolo() && $this->plans->hasFeature($id, 'timesheet')
                ? $this->timesheet->projectedPayroll($id, $start->format('Y-m-d'), $end->format('Y-m-d'))
                : 0;
            $purchases = $this->repo->openPurchases($id, $start->format('Y-m-d'), $end->format('Y-m-d'), $i === 0);
            $inflow = $serviceIncome + $receivables + $products + $passIncome;
            $outflow = $recurring + $otherExpenses + $payroll + $purchases;

            $periods[] = [
                'label' => $monthStart->format('Y. m.'), 'from' => $start->format('Y-m-d'), 'to' => $end->format('Y-m-d'), 'partial' => $i === 0,
                'inflow' => [
                    'booked_huf' => $booked, 'booked_expected_huf' => $bookedExpected, 'historic_services_huf' => $historicServices, 'services_huf' => $serviceIncome,
                    'services_source' => $bookedExpected >= $historicServices ? 'booked' : 'history', 'receivables_huf' => $receivables,
                    'products_huf' => $products, 'passes_huf' => $passIncome, 'total_huf' => $inflow,
                ],
                'outflow' => ['recurring_huf' => $recurring, 'other_expenses_huf' => $otherExpenses, 'payroll_huf' => $payroll, 'purchases_huf' => $purchases, 'total_huf' => $outflow],
                'net_huf' => $inflow - $outflow,
            ];
        }

        return ['periods' => $periods, 'assumptions' => [
            'show_rate' => (int) round($showRate * 100), 'history_months' => self::HISTORY_MONTHS, 'avg_services_huf' => $history['services'],
            'avg_products_huf' => $history['products'], 'avg_passes_huf' => $history['passes'], 'avg_other_expenses_huf' => $history['other_expenses'],
        ]];
    }

    /** Lefoglalt, még élő időpontok helyszínen fizetendő része. */
    private function bookedIncome(int $businessId, \DateTimeImmutable $start, \DateTimeImmutable $end): int
    {
        $now = $this->clock->now();
        $from = $start > $now ? $start : $now;
        $to = $end->modify('+1 day')->setTime(0, 0);
        $total = 0;
        foreach ($this->repo->liveAppointments($businessId, $from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')) as $a) {
            $price = $a['customer_pass_id'] !== null ? (int) ($a['addons_price_huf'] ?? 0) : (int) ($a['total_price_huf'] ?? 0);
            $paidOnline = $a['payment_status'] === 'paid' ? (int) ($a['payment_amount_huf'] ?? 0) : 0;
            $total += max(0, $price - $paidOnline);
        }

        return $total;
    }

    /** Megjelenési arány az elmúlt 90 napból: megtartott / (megtartott + no-show + lemondott). */
    private function showRate(int $businessId): float
    {
        $now = $this->clock->now();
        $counts = $this->repo->closedByStatus($businessId, $now->modify('-90 days')->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s'));
        $total = array_sum($counts);

        return $total >= 10 ? ($counts['completed'] ?? 0) / $total : 1.0;
    }

    /** Ismétlődő (havi) kiadások előfordulásai az időszakban. */
    private function recurring(int $businessId, \DateTimeImmutable $start, \DateTimeImmutable $end): int
    {
        $total = 0;
        foreach ($this->repo->recurringExpenses($businessId) as $e) {
            $next = new \DateTimeImmutable($e['next_occurrence_at']);
            for ($date = $next > $start ? $next : $start; $date <= $end; $date = $date->modify('+1 month')) {
                $total += (int) $e['amount_huf'];
            }
        }

        return $total;
    }

    /** Havi átlagok az elmúlt HISTORY_MONTHS lezárt hónapból. @return array{services: int, products: int, passes: int, other_expenses: int} */
    private function history(int $businessId): array
    {
        $to = $this->clock->now()->modify('first day of this month')->setTime(0, 0);
        $from = $to->modify('-' . self::HISTORY_MONTHS . ' months');
        $f = $from->format('Y-m-d H:i:s');
        $t = $to->format('Y-m-d H:i:s');
        $lastDay = $to->modify('-1 day')->format('Y-m-d');
        $products = array_sum($this->repo->productSalesByVat($businessId, $f, $t));
        $other = $this->repo->otherExpenses($businessId, $from->format('Y-m-d'), $lastDay) - $this->repo->purchaseLinkedExpenses($businessId, $from->format('Y-m-d'), $lastDay);

        return [
            'services' => intdiv($this->repo->collectedServiceIncome($businessId, $f, $t), self::HISTORY_MONTHS),
            'products' => intdiv($products, self::HISTORY_MONTHS),
            'passes' => intdiv($this->repo->passSoldTotal($businessId, $f, $t), self::HISTORY_MONTHS),
            'other_expenses' => intdiv($other, self::HISTORY_MONTHS),
        ];
    }
}
