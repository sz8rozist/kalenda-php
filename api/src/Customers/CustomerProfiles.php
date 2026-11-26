<?php

declare(strict_types=1);

namespace App\Customers;

use App\Business\BusinessMapper;
use App\Entity\Business;
use Psr\Clock\ClockInterface;

/** Az ügyfél vállalkozás-specifikus profilja (belső jegyzet, előleg-mentesség, marketing-hozzájárulás) és a no-show védelem. */
final class CustomerProfiles
{
    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly BusinessMapper $mapper,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Customer::profileFor – firstOrCreate. @return array<string, mixed> */
    public function profileFor(int $businessId, int $customerId): array
    {
        $profile = $this->customers->profile($businessId, $customerId);
        if ($profile === null) {
            $this->customers->insertProfile($businessId, $customerId, $this->stamp());
            $profile = $this->customers->profile($businessId, $customerId) ?? throw new \LogicException('A profil nem hozható létre.');
        }

        return $profile;
    }

    /** A leiratkozó token egyszer jön létre. @param array<string, mixed> $profile */
    public function setMarketingConsent(array $profile, bool $consent): void
    {
        $values = ['marketing_consent' => (int) $consent, 'marketing_consent_at' => $this->stamp()];
        if (($profile['unsubscribe_token'] ?? null) === null) {
            $values['unsubscribe_token'] = bin2hex(random_bytes(24));
        }
        $this->customers->updateProfile((int) $profile['id'], $values, $this->stamp());
    }

    /** A védelem be van kapcsolva, az ügyfél elérte a "nem jelent meg" küszöböt, és a tulajdonos nem mentesítette. */
    public function requiresDeposit(Business $business, int $customerId): bool
    {
        $threshold = $business->getNoShowThreshold();
        if ($threshold === null || !$this->mapper->onlinePaymentsEnabled($business)) {
            return false;
        }
        $profile = $this->customers->profile((int) $business->getId(), $customerId);
        if ($profile !== null && (bool) $profile['deposit_exempt']) {
            return false;
        }

        return $this->customers->noShowCount((int) $business->getId(), $customerId) >= $threshold;
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
