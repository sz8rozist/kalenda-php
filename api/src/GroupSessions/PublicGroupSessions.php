<?php

declare(strict_types=1);

namespace App\GroupSessions;

use App\Business\Deposits;
use App\Http\ApiDates;
use App\Offering\ServiceRepository;
use App\PublicBooking\PublicBusinesses;
use App\Staff\StaffRepository;
use App\Subscription\Plans;
use Psr\Clock\ClockInterface;

/** A közelgő csoportos alkalmak a nyilvános foglalási oldalon (hitelesítés nélkül). */
final class PublicGroupSessions
{
    /** Ennyi napra előre listázzuk az alkalmakat. */
    private const HORIZON_DAYS = 120;

    public function __construct(
        private readonly PublicBusinesses $businesses,
        private readonly GroupSessionRepository $sessions,
        private readonly ServiceRepository $services,
        private readonly StaffRepository $staff,
        private readonly Deposits $deposits,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function upcoming(string $slug): array
    {
        $business = $this->businesses->activeBySlug($slug);
        $businessId = (int) $business->getId();
        // Kikapcsolt módnál vagy csomag nélkül nincs csoportos foglalás: üres lista (a felület elrejti a szakaszt), nem hiba.
        if (!$business->isGroupSessionsEnabled() || !$this->plans->hasFeature($businessId, 'group_sessions')) {
            return [];
        }

        $now = $this->clock->now();
        $rows = $this->sessions->upcoming($businessId, $now->format('Y-m-d H:i:s'), $now->modify('+' . self::HORIZON_DAYS . ' days')->format('Y-m-d H:i:s'));
        $booked = $this->sessions->activeCounts(array_map(static fn (array $g) => (int) $g['id'], $rows));

        $result = [];
        foreach ($rows as $g) {
            $service = $this->services->find($businessId, (int) $g['service_id']);
            // Inaktívvá tett szolgáltatás alkalmai nem jelennek meg.
            if ($service === null || !$service['is_active']) {
                continue;
            }
            $staff = $this->staff->find($businessId, (int) $g['staff_id']);
            $left = max(0, (int) $g['capacity'] - ($booked[(int) $g['id']] ?? 0));
            $result[] = [
                'id' => (int) $g['id'],
                'starts_at' => ApiDates::local(new \DateTimeImmutable($g['starts_at'])),
                'ends_at' => ApiDates::local(new \DateTimeImmutable($g['ends_at'])),
                'capacity' => (int) $g['capacity'],
                'places_left' => $left,
                'full' => $left === 0,
                'price_huf' => GroupSessionService::effectivePrice($g, $service),
                'requires_payment' => $this->deposits->requiresPayment($business, $service),
                'deposit_label' => $this->deposits->label($business, $service),
                'notes' => $g['notes'],
                'service' => ['id' => (int) $service['id'], 'name' => $service['name'], 'description' => $service['description'], 'color' => $service['color'], 'duration_minutes' => (int) $service['duration_minutes']],
                'staff_name' => $staff['name'] ?? null,
            ];
        }

        return $result;
    }
}
