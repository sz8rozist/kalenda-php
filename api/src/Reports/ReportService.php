<?php

declare(strict_types=1);

namespace App\Reports;

use App\Business\BusinessAccess;
use App\Http\ApiException;
use App\Subscription\Plans;
use Psr\Clock\ClockInterface;

/** Pénzügyi riportok: könyvelői havi csomag (accounting_report), cash-flow előrejelzés (cashflow). */
final class ReportService
{
    public function __construct(
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly AccountingReportService $accounting,
        private readonly CashflowService $cashflow,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, mixed> */
    public function accounting(int $businessId, ?string $month): array
    {
        $business = $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'accounting_report');

        return $this->accounting->build($business, $this->resolve($month));
    }

    /** @return array{content: string, file_name: string} */
    public function accountingDownload(int $businessId, ?string $month): array
    {
        $business = $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'accounting_report');
        $resolved = $this->resolve($month);

        return ['content' => $this->accounting->zip($this->accounting->build($business, $resolved)), 'file_name' => 'konyveloi-riport-' . $business->getSlug() . '-' . $resolved . '.zip'];
    }

    /** @return array<string, mixed> */
    public function cashflow(int $businessId): array
    {
        $business = $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'cashflow');

        return $this->cashflow->forecast($business);
    }

    /** Alapértelmezés az előző (lezárt) hónap – a könyvelőnek jellemzően az kell. */
    private function resolve(?string $month): string
    {
        if ($month === null || $month === '') {
            return $this->clock->now()->modify('first day of last month')->format('Y-m');
        }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            throw ApiException::field('month', 'A hónap formátuma ÉÉÉÉ-HH kell legyen.');
        }

        return $month;
    }
}
