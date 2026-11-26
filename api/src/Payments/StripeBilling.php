<?php

declare(strict_types=1);

namespace App\Payments;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/**
 * A vállalkozói ELŐFIZETÉS Stripe Billinggel (a platform fiókjában). Hibánál a metódusok naplóznak és hibaüzenetet / null-t / false-t
 * adnak vissza (a hívó 502-t csinál belőle).
 */
final class StripeBilling
{
    private const NOT_CONFIGURED = 'Stripe nincs konfigurálva (STRIPE_SECRET hiányzik).';

    public function __construct(
        private readonly StripeClient $stripe,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%app.stripe_price_basic%')] private readonly ?string $priceBasic,
        #[Autowire('%app.stripe_price_professional%')] private readonly ?string $priceProfessional,
    ) {
    }

    /** A legutóbbi aktív előfizetés-sor. @return array<string, mixed>|null */
    public function activeSubscription(int $businessId): ?array
    {
        $row = $this->db->fetchAssociative("SELECT * FROM subscriptions WHERE business_id = ? AND status = 'active' ORDER BY created_at DESC, id DESC LIMIT 1", [$businessId]);

        return $row === false ? null : $row;
    }

    /**
     * Új (még Stripe-azonosító nélküli) előfizetés-sor – a checkout lezárásakor ide kötjük a Stripe-előfizetést.
     *
     * @return array<string, mixed>
     */
    public function createSubscriptionRow(int $businessId, string $plan = 'trial'): array
    {
        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $this->db->insert('subscriptions', ['uuid' => Uuid::v4()->toRfc4122(), 'business_id' => $businessId, 'plan' => $plan, 'status' => 'active', 'created_at' => $stamp, 'updated_at' => $stamp]);

        return $this->db->fetchAssociative('SELECT * FROM subscriptions WHERE id = ?', [$this->db->lastInsertId()]) ?: [];
    }

    /** Meglévő Stripe Customer, vagy új létrehozása (a stripe_customer_id az aktív előfizetés-soron). @param array<string, mixed> $business */
    public function getOrCreateCustomer(array $business): ?string
    {
        if (!$this->stripe->isConfigured()) {
            return null;
        }
        $subscription = $this->activeSubscription((int) $business['id']);
        if ($subscription !== null && ($subscription['stripe_customer_id'] ?? '') !== '') {
            return (string) $subscription['stripe_customer_id'];
        }
        try {
            $id = (string) $this->stripe->post('/v1/customers', ['email' => $business['email'], 'name' => $business['name'], 'metadata' => ['business_id' => $business['id']]])['id'];
            if ($subscription !== null) {
                $this->db->update('subscriptions', ['stripe_customer_id' => $id, 'updated_at' => $this->clock->now()->format('Y-m-d H:i:s')], ['id' => $subscription['id']]);
            }

            return $id;
        } catch (\Throwable $e) {
            $this->logger->error('Stripe customer létrehozási hiba (business #{id}): {message}', ['id' => $business['id'], 'message' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Checkout session az előfizetéshez (mode: subscription).
     *
     * @param array<string, mixed> $business
     *
     * @return array{url: ?string, error: ?string}
     */
    public function createCheckoutSession(array $business, string $plan): array
    {
        if (!$this->stripe->isConfigured()) {
            return ['url' => null, 'error' => self::NOT_CONFIGURED];
        }
        $priceId = $this->priceId($plan);
        if ($priceId === null) {
            return ['url' => null, 'error' => 'Nincs beállítva Stripe ár ehhez a csomaghoz (' . $plan . ') – hiányzó STRIPE_PRICE_* env változó.'];
        }
        $customerId = $this->getOrCreateCustomer($business);
        if ($customerId === null) {
            return ['url' => null, 'error' => 'Nem sikerült létrehozni a Stripe ügyfelet.'];
        }
        try {
            $base = rtrim($this->frontendUrl, '/') . '/business/' . $business['id'] . '/subscription';
            $session = $this->stripe->post('/v1/checkout/sessions', [
                'customer' => $customerId, 'payment_method_types' => ['card'], 'line_items' => [['price' => $priceId, 'quantity' => 1]], 'mode' => 'subscription',
                'metadata' => ['business_id' => $business['id'], 'plan' => $plan, 'type' => 'subscription'],
                // A {CHECKOUT_SESSION_ID} helyőrzőt a Stripe tölti ki.
                'success_url' => $base . '/success?session_id={CHECKOUT_SESSION_ID}', 'cancel_url' => $base,
            ]);

            return ['url' => $session['url'] ?? null, 'error' => null];
        } catch (\Throwable $e) {
            $this->logger->error('Stripe subscription checkout hiba (business #{id}): {message}', ['id' => $business['id'], 'message' => $e->getMessage()]);

            return ['url' => null, 'error' => 'Nem sikerült elindítani az előfizetést. Próbáld újra.'];
        }
    }

    /** Előfizetés-checkout lekérdezése (a success oldalon azonnali szinkronhoz). @return array<string, mixed>|null */
    public function retrieveSubscriptionCheckoutSession(string $sessionId): ?array
    {
        if (!$this->stripe->isConfigured()) {
            return null;
        }
        try {
            return $this->stripe->getRaw('/v1/checkout/sessions/' . rawurlencode($sessionId) . '?expand[]=subscription');
        } catch (\Throwable $e) {
            $this->logger->error('Stripe subscription session lekérdezési hiba: {message}', ['message' => $e->getMessage()]);

            return null;
        }
    }

    /** Stripe Customer Portal – kártya, számlák, előfizetés kezelése. @param array<string, mixed> $business @return array{url: ?string, error: ?string} */
    public function createBillingPortalSession(array $business): array
    {
        if (!$this->stripe->isConfigured()) {
            return ['url' => null, 'error' => self::NOT_CONFIGURED];
        }
        $subscription = $this->activeSubscription((int) $business['id']);
        if ($subscription === null || ($subscription['stripe_customer_id'] ?? '') === '') {
            return ['url' => null, 'error' => 'Ehhez a vállalkozáshoz még nincs Stripe ügyfél – először válassz egy fizetős csomagot.'];
        }
        try {
            $session = $this->stripe->post('/v1/billing_portal/sessions', [
                'customer' => $subscription['stripe_customer_id'], 'return_url' => rtrim($this->frontendUrl, '/') . '/business/' . $business['id'] . '/subscription',
            ]);

            return ['url' => $session['url'] ?? null, 'error' => null];
        } catch (\Throwable $e) {
            $this->logger->error('Stripe billing portal hiba (business #{id}): {message}', ['id' => $business['id'], 'message' => $e->getMessage()]);

            return ['url' => null, 'error' => 'Nem sikerült megnyitni a számlázási portált.'];
        }
    }

    /** Előfizetés lemondása: a folyó időszak végéig aktív marad, utána a customer.subscription.deleted webhook állítja lejártra. */
    public function cancelSubscription(int $businessId): bool
    {
        $subscription = $this->activeSubscription($businessId);
        if ($subscription === null || ($subscription['stripe_subscription_id'] ?? '') === '') {
            return true; // nincs valódi (fizetős) előfizetés – nincs mit lemondani
        }

        return $this->setCancelAtPeriodEnd($subscription, true);
    }

    /** A lemondás visszavonása (az időszak végi megszűnés törlése). */
    public function resumeSubscription(int $businessId): bool
    {
        $subscription = $this->activeSubscription($businessId);
        if ($subscription === null || ($subscription['stripe_subscription_id'] ?? '') === '') {
            return false;
        }

        return $this->setCancelAtPeriodEnd($subscription, false);
    }

    /** Le van-e mondva az előfizetés (a számlázási időszak végén megszűnik). Hiba esetén hamis. */
    public function isCanceling(int $businessId): bool
    {
        $subscription = $this->activeSubscription($businessId);
        if ($subscription === null || ($subscription['stripe_subscription_id'] ?? '') === '' || !$this->stripe->isConfigured()) {
            return false;
        }
        try {
            return (bool) ($this->stripe->get('/v1/subscriptions/' . $subscription['stripe_subscription_id'])['cancel_at_period_end'] ?? false);
        } catch (\Throwable $e) {
            $this->logger->warning('Stripe subscription lekérdezési hiba (business #{id}): {message}', ['id' => $businessId, 'message' => $e->getMessage()]);

            return false;
        }
    }

    public function priceId(string $plan): ?string
    {
        $id = match ($plan) {
            'basic' => $this->priceBasic,
            'professional' => $this->priceProfessional,
            default => null,
        };

        return $id === null || trim($id) === '' ? null : trim($id);
    }

    /** @param array<string, mixed> $subscription */
    private function setCancelAtPeriodEnd(array $subscription, bool $cancel): bool
    {
        if (!$this->stripe->isConfigured()) {
            return false;
        }
        try {
            $this->stripe->post('/v1/subscriptions/' . $subscription['stripe_subscription_id'], ['cancel_at_period_end' => $cancel ? 'true' : 'false']);

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Stripe subscription módosítási hiba (business #{id}): {message}', ['id' => $subscription['business_id'], 'message' => $e->getMessage()]);

            return false;
        }
    }
}
