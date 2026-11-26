<?php

declare(strict_types=1);

namespace App\Business;

use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Az irányítópult összeállítása; a csomaghoz nem tartozó blokkok üresek maradnak.
 *
 * Átmeneti: a darabszámok készek; a mai foglalások listája (`today`), az analitika (havi trend, no-show, top szolgáltatások,
 * heti bevétel), a kiadások, a bérköltség és a kintlévőség a foglalás- / pénzügyi fázisban (3., 5.) töltődik fel – addig üres / null.
 * A `has_*` jelzők már a csomagot tükrözik.
 */
final class DashboardService
{
    public function __construct(
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, mixed> */
    public function dashboard(int $businessId): array
    {
        $business = $this->access->owned($businessId);
        $now = $this->clock->now();
        $dayStart = $now->setTime(0, 0)->format('Y-m-d H:i:s');
        $dayEnd = $now->setTime(0, 0)->modify('+1 day')->format('Y-m-d H:i:s');

        $hasAnalytics = $this->plans->hasFeature($businessId, 'analytics');
        $hasInventory = $this->plans->hasFeature($businessId, 'inventory');
        $hasExpenses = $this->plans->hasFeature($businessId, 'expenses');

        return [
            'counts' => [
                'appointments' => $this->count('SELECT COUNT(*) FROM appointments WHERE business_id = ?', [$businessId]),
                'appointments_today' => $this->count(
                    "SELECT COUNT(*) FROM appointments WHERE business_id = ? AND starts_at >= ? AND starts_at < ? AND status <> 'cancelled'",
                    [$businessId, $dayStart, $dayEnd],
                ),
                'confirmed_appointments' => $this->count("SELECT COUNT(*) FROM appointments WHERE business_id = ? AND status = 'confirmed'", [$businessId]),
                'staff' => $this->count("SELECT COUNT(*) FROM staff WHERE business_id = ? AND kind = 'person' AND is_active = 1", [$businessId]),
                'services' => $this->count('SELECT COUNT(*) FROM services WHERE business_id = ? AND is_active = 1', [$businessId]),
            ],
            'today' => [],
            'has_analytics' => $hasAnalytics,
            'monthly_trend' => [],
            'no_show_stats' => null,
            'top_services' => [],
            'top_staff' => [],
            'has_inventory' => $hasInventory,
            'low_stock_count' => 0,
            'has_expenses' => $hasExpenses,
            'monthly_expenses' => [],
            'payroll_this_month' => null,
            'receivables' => null,
            'week_revenue' => null,
            'is_solo' => $business->isSolo(),
        ];
    }

    /** @param list<mixed> $params */
    private function count(string $sql, array $params): int
    {
        return (int) $this->db->fetchOne($sql, $params);
    }
}
