<?php

declare(strict_types=1);

namespace App\Payments;

use App\Business\BusinessAccess;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * A vállalkozás Kalenda-előfizetése (Stripe Billing). A fizetés és a kártyakezelés a Stripe saját felületén zajlik: a checkout /
 * portal végpont URL-t ad, a kliens oda navigál. A hiteles állapotot a webhook állítja.
 */
final class SubscriptionService
{
    public function __construct(
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly StripeBilling $billing,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, mixed> */
    public function show(int $businessId): array
    {
        $this->access->owned($businessId);

        return $this->state($businessId);
    }

    /** Fizetős csomagra váltás – Stripe Checkout URL. @return array{url: string} */
    public function checkout(int $businessId, string $plan): array
    {
        $this->access->owned($businessId);
        $this->ensureEnabled();

        return $this->url($this->billing->createCheckoutSession($this->businessRow($businessId), $plan), 'Nem sikerült elindítani a fizetést.');
    }

    /**
     * Visszatérés a Checkoutból: a webhook a hiteles forrás, de itt is szinkronizálunk, hogy ne lássa pár másodpercig a régi csomagot.
     * Csak ennek a vállalkozásnak az előfizetési munkamenete fogadható el.
     *
     * @return array<string, mixed>
     */
    public function confirm(int $businessId, string $sessionId): array
    {
        $this->access->owned($businessId);
        $session = $this->billing->retrieveSubscriptionCheckoutSession($sessionId);
        if ($session !== null
            && PaymentConfirmation::text($session['metadata']['type'] ?? null) === 'subscription'
            && (string) $businessId === PaymentConfirmation::text($session['metadata']['business_id'] ?? null)
            && ($session['payment_status'] ?? null) !== 'unpaid') {
            $this->applyCheckout($businessId, $session);
        }

        return $this->state($businessId);
    }

    /**
     * A checkout lezárása: az előfizetés-sor csomagja és a Stripe-azonosítók beállítása (közös a visszatérés és a webhook között; idempotens).
     *
     * @param array<string, mixed> $session
     */
    public function applyCheckout(int $businessId, array $session): void
    {
        $plan = PaymentConfirmation::text($session['metadata']['plan'] ?? null);
        if ($plan === null || $plan === '') {
            return;
        }
        $subscription = $this->billing->activeSubscription($businessId) ?? $this->billing->createSubscriptionRow($businessId);
        $customer = self::objectId($session['customer'] ?? null);
        $stripeSubscription = self::objectId($session['subscription'] ?? null);
        $this->db->update('subscriptions', [
            'plan' => $plan, 'status' => 'active',
            'stripe_customer_id' => $customer ?? $subscription['stripe_customer_id'],
            'stripe_subscription_id' => $stripeSubscription ?? $subscription['stripe_subscription_id'],
            'updated_at' => $this->clock->now()->format('Y-m-d H:i:s'),
        ], ['id' => $subscription['id']]);
    }

    /**
     * Az előfizetés lemondása: a Stripe-nál lemondja a folyó előfizetést – az időszak végéig aktív marad, utána a webhook állítja
     * helyben is lejártra (a fiók csak a csomagválasztásig használható).
     *
     * @return array<string, mixed>
     */
    public function cancel(int $businessId): array
    {
        $this->access->owned($businessId);
        if (!$this->billing->cancelSubscription($businessId)) {
            throw new ApiException(502, 'Nem sikerült lemondani az előfizetést. Próbáld újra, vagy keress minket.');
        }

        return $this->state($businessId);
    }

    /** A lemondás visszavonása: az előfizetés az időszak végén is megújul. @return array<string, mixed> */
    public function resume(int $businessId): array
    {
        $this->access->owned($businessId);
        if (!$this->billing->resumeSubscription($businessId)) {
            throw new ApiException(502, 'Nem sikerült visszavonni a lemondást. Próbáld újra, vagy keress minket.');
        }

        return $this->state($businessId);
    }

    /** Stripe Billing Portal (számlák, kártya) – URL. @return array{url: string} */
    public function portal(int $businessId): array
    {
        $this->access->owned($businessId);
        $this->ensureEnabled();

        return $this->url($this->billing->createBillingPortalSession($this->businessRow($businessId)), 'Nem sikerült megnyitni a portált.');
    }

    /** Kibontott objektum esetén az id-ja, különben maga a szöveges azonosító. */
    public static function objectId(mixed $node): ?string
    {
        return is_array($node) ? PaymentConfirmation::text($node['id'] ?? null) : PaymentConfirmation::text($node);
    }

    /** @return array<string, mixed> */
    private function state(int $businessId): array
    {
        $subscription = $this->billing->activeSubscription($businessId);
        $canceling = $subscription !== null && $this->billing->isCanceling($businessId);
        // A Laravel „date” cast JSON-ja: az éjféli helyi időpont UTC-ben.
        $date = static fn (?string $d): ?string => $d === null ? null : ApiDates::utc(new \DateTimeImmutable($d . ' 00:00:00', new \DateTimeZone('Europe/Budapest')));

        return [
            'current_plan' => $this->plans->planKey($businessId),
            'subscription' => $subscription === null ? null : [
                'plan' => $subscription['plan'], 'status' => $subscription['status'], 'trial_ends_at' => $date($subscription['trial_ends_at']),
                'current_period_end' => $date($subscription['current_period_end']), 'canceling' => $canceling,
                'created_at' => $subscription['created_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($subscription['created_at'])),
            ],
            'plans' => Plans::catalog(),
            'billing_live' => $this->plans->billingIsLive(),
        ];
    }

    /** @return array<string, mixed> */
    private function businessRow(int $businessId): array
    {
        return $this->db->fetchAssociative('SELECT * FROM businesses WHERE id = ?', [$businessId]) ?: throw ApiException::notFound();
    }

    private function ensureEnabled(): void
    {
        if (!$this->plans->billingIsLive()) {
            throw new ApiException(409, 'Az online fizetés jelenleg nem elérhető.');
        }
    }

    /**
     * @param array{url: ?string, error: ?string} $result
     *
     * @return array{url: string}
     */
    private function url(array $result, string $fallback): array
    {
        if ($result['url'] === null || $result['url'] === '') {
            throw new ApiException(502, $result['error'] ?? $fallback);
        }

        return ['url' => $result['url']];
    }
}
