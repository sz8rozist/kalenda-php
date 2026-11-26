<?php

declare(strict_types=1);

namespace App\PublicBooking;

use App\Business\Deposits;
use App\Media\MediaService;
use App\Offering\Rentals;
use App\Offering\ServiceRepository;
use App\Staff\StaffRepository;
use App\Subscription\Plans;

/** A bérelhető pályák / termek a nyilvános foglalási oldalon (hitelesítés nélkül): bérlés-szolgáltatásonként a hozzá rendelt, aktív erőforrások. */
final class PublicRentals
{
    public function __construct(
        private readonly PublicBusinesses $businesses,
        private readonly ServiceRepository $services,
        private readonly StaffRepository $staff,
        private readonly Deposits $deposits,
        private readonly Plans $plans,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function list(string $slug): array
    {
        $business = $this->businesses->activeBySlug($slug);
        $businessId = (int) $business->getId();
        // Kikapcsolt módnál vagy csomag nélkül nincs bérlés: üres lista (a felület elrejti a szakaszt), nem hiba.
        if (!$business->isRentalsEnabled() || !$this->plans->hasFeature($businessId, 'rentals')) {
            return [];
        }

        $rentals = array_values(array_filter($this->services->forBusiness($businessId), static fn (array $s) => $s['is_active'] && $s['is_rental']));
        $resources = array_values(array_filter($this->staff->forBusiness($businessId), static fn (array $s) => $s['is_active'] && $s['kind'] === 'resource'));
        if ($rentals === [] || $resources === []) {
            return [];
        }
        $links = $this->staff->serviceIds(array_map(static fn (array $r) => (int) $r['id'], $resources));

        $result = [];
        foreach ($rentals as $service) {
            $rows = [];
            foreach ($resources as $r) {
                if (in_array((int) $service['id'], $links[(int) $r['id']] ?? [], true)) {
                    $rows[] = ['id' => (int) $r['id'], 'name' => $r['name'], 'description' => $r['bio'], 'color' => $r['color'], 'photo_url' => MediaService::url($r['photo_path'] ?? null)];
                }
            }
            if ($rows === []) {
                continue;
            }
            $result[] = [
                'id' => (int) $service['id'],
                'name' => $service['name'],
                'description' => $service['description'],
                'color' => $service['color'],
                'min_minutes' => (int) $service['duration_minutes'],
                'max_minutes' => Rentals::maxMinutes($service),
                'step_minutes' => Rentals::step($service),
                'price_per_hour_huf' => $service['price_huf'] === null ? null : (int) $service['price_huf'],
                'requires_payment' => $this->deposits->requiresPayment($business, $service),
                'deposit_label' => $this->deposits->label($business, $service),
                'resources' => $rows,
            ];
        }

        return $result;
    }
}
