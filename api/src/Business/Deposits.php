<?php

declare(strict_types=1);

namespace App\Business;

use App\Entity\Business;

/**
 * Az online előleg szabályai (a Java `Deposits`): a szolgáltatásra érvényes fizetési mód a szolgáltatás saját beállítása,
 * ennek hiányában a vállalkozásé; kikapcsolt online fizetésnél mindig "none".
 */
final class Deposits
{
    /** A Stripe minimális online fizetése (HUF). */
    public const MIN_ONLINE_PAYMENT_HUF = 1000;

    public function __construct(private readonly BusinessMapper $businesses)
    {
    }

    /** @param array<string, mixed> $service */
    public function effectiveType(Business $business, array $service): string
    {
        if (!$this->businesses->onlinePaymentsEnabled($business)) {
            return 'none';
        }
        if ($service['deposit_type'] !== null) {
            return (string) $service['deposit_type'];
        }

        return $business->getDepositType();
    }

    /** @param array<string, mixed> $service */
    public function effectivePercentage(Business $business, array $service): ?int
    {
        $value = $service['deposit_type'] !== null ? $service['deposit_percentage'] : $business->getDepositPercentage();

        return $value === null ? null : (int) $value;
    }

    /**
     * @param array<string, mixed> $service
     * @param int|null             $price   a foglalás teljes ára, ha eltér a szolgáltatásétól (pl. kiegészítőkkel); null = a szolgáltatás ára
     */
    public function amountFor(Business $business, array $service, ?int $price = null): int
    {
        $total = $price ?? (int) ($service['price_huf'] ?? 0);
        $amount = match ($this->effectiveType($business, $service)) {
            'full' => $total,
            'percentage' => (int) ceil($total * ($this->effectivePercentage($business, $service) ?? 0) / 100),
            default => 0,
        };

        return self::withMinimum($amount, $total);
    }

    public static function withMinimum(int $amount, int $total): int
    {
        if ($amount <= 0 || $amount >= self::MIN_ONLINE_PAYMENT_HUF) {
            return $amount;
        }

        return $total >= self::MIN_ONLINE_PAYMENT_HUF ? self::MIN_ONLINE_PAYMENT_HUF : 0;
    }

    /**
     * Emberi olvasásra a foglalási oldalra: "20% előleg foglaláskor" / "Teljes összeg előre fizetendő".
     *
     * @param array<string, mixed> $service
     */
    public function label(Business $business, array $service): ?string
    {
        return match ($this->effectiveType($business, $service)) {
            'full' => 'Teljes összeg előre fizetendő',
            'percentage' => ($this->effectivePercentage($business, $service) ?? 0) . '% előleg foglaláskor',
            default => null,
        };
    }

    /** @param array<string, mixed> $service */
    public function requiresPayment(Business $business, array $service): bool
    {
        return $this->effectiveType($business, $service) !== 'none';
    }

    public function businessLabel(Business $business): ?string
    {
        $type = !$this->businesses->onlinePaymentsEnabled($business) ? 'none' : $business->getDepositType();

        return match ($type) {
            'full' => 'Teljes összeg előre fizetendő',
            'percentage' => ($business->getDepositPercentage() ?? 0) . '% előleg foglaláskor',
            default => null,
        };
    }

    public function businessRequiresPayment(Business $business): bool
    {
        return $this->businesses->onlinePaymentsEnabled($business) && $business->getDepositType() !== 'none';
    }

    /** "Lemondás 24 órán belül nem visszatéríthető" – a beállított óraszámmal. */
    public static function refundPolicyText(Business $business): string
    {
        return 'Lemondás ' . $business->getRefundCutoffHours() . ' órán belül nem visszatéríthető.';
    }
}
