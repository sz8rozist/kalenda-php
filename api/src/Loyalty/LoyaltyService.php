<?php

declare(strict_types=1);

namespace App\Loyalty;

use App\Business\BusinessAccess;
use App\Customers\CustomerRepository;
use App\Dto\Request\LoyaltyAdjustRequest;
use App\Dto\Request\LoyaltySettingsRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Security\CurrentUser;
use App\Subscription\Plans;
use Psr\Clock\ClockInterface;

/** Hűségprogram a vállalkozó felületén (csomag: loyalty): beállítások, ranglista, beváltás és korrekció ügyfelenként. */
final class LoyaltyService
{
    public function __construct(
        private readonly LoyaltyRepository $loyalty,
        private readonly LoyaltyProgram $program,
        private readonly CustomerRepository $customers,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly CurrentUser $currentUser,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, mixed> */
    public function overview(int $businessId): array
    {
        $this->authorize($businessId);
        $leaderboard = array_map(static fn (array $r) => [
            'customer_id' => (int) $r['customer_id'], 'name' => $r['name'] ?? '—', 'email' => $r['email'],
            'balance' => (int) $r['balance'], 'earned' => (int) $r['earned'],
        ], $this->loyalty->leaderboard($businessId, 50));
        $recent = array_map(static fn (array $t) => [
            'id' => (int) $t['id'], 'customer_id' => (int) $t['customer_id'], 'points' => (int) $t['points'], 'reason' => $t['reason'], 'note' => $t['note'],
            'created_at' => $t['created_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($t['created_at'])),
            'customer' => $t['customer_name'] === null ? null : ['id' => (int) $t['customer_id'], 'name' => $t['customer_name']],
        ], $this->loyalty->recent($businessId, 20));
        $monthStart = $this->clock->now()->modify('first day of this month')->format('Y-m-d 00:00:00');

        return [
            'settings' => $this->settings($businessId),
            'leaderboard' => $leaderboard,
            'recent' => $recent,
            'stats' => [
                'outstanding_points' => $this->loyalty->outstanding($businessId),
                'members' => count($leaderboard),
                'redeemed_this_month' => $this->loyalty->redeemedSince($businessId, $monthStart),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function updateSettings(int $businessId, LoyaltySettingsRequest $request): array
    {
        $this->authorize($businessId);
        $this->loyalty->updateSettings($businessId, [
            'loyalty_enabled' => (int) $request->loyaltyEnabled,
            'loyalty_points_per_1000_huf' => $request->loyaltyPointsPer1000Huf,
            'loyalty_reward_points' => $request->loyaltyRewardPoints,
            'loyalty_reward_value_huf' => $request->loyaltyRewardValueHuf,
        ], $this->clock->now()->format('Y-m-d H:i:s'));

        return $this->settings($businessId);
    }

    /** A jutalom beváltása: a válasz a megadandó kedvezmény összegét adja. @return array<string, int> */
    public function redeem(int $businessId, int $customerId): array
    {
        $this->authorize($businessId);
        $this->ensureCustomerOf($businessId, $customerId);
        $value = $this->program->redeem($businessId, $customerId, $this->currentUser->user()->getId());

        return ['discount_huf' => $value, 'balance' => $this->loyalty->balance($businessId, $customerId)];
    }

    /** @return array<string, int> */
    public function adjust(int $businessId, int $customerId, LoyaltyAdjustRequest $request): array
    {
        $this->authorize($businessId);
        $this->ensureCustomerOf($businessId, $customerId);
        if ($request->points === 0) {
            throw ApiException::field('points', 'A pontszám nem lehet nulla.');
        }
        $this->program->adjust($businessId, $customerId, (int) $request->points, (string) $request->note, $this->currentUser->user()->getId());

        return ['balance' => $this->loyalty->balance($businessId, $customerId)];
    }

    private function authorize(int $businessId): void
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'loyalty');
    }

    private function ensureCustomerOf(int $businessId, int $customerId): void
    {
        if ($this->customers->findCustomer($customerId) === null || !$this->customers->hasAppointment($businessId, $customerId)) {
            throw ApiException::notFound('');
        }
    }

    /** @return array<string, mixed> */
    private function settings(int $businessId): array
    {
        $s = $this->loyalty->settings($businessId);

        return [
            'loyalty_enabled' => (bool) $s['loyalty_enabled'],
            'loyalty_points_per_1000_huf' => (int) $s['loyalty_points_per_1000_huf'],
            'loyalty_reward_points' => (int) $s['loyalty_reward_points'],
            'loyalty_reward_value_huf' => (int) $s['loyalty_reward_value_huf'],
        ];
    }
}
