<?php

declare(strict_types=1);

namespace App\Payments;

use App\Business\BusinessMapper;
use App\Repository\BusinessRepository;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Foglalási előleg / bérletvásárlás Stripe Checkouttal, direct charge-dzsel: az ügyfél közvetlenül a vállalkozó Connect-fiókjára
 * fizet (a Checkout a Stripe-Account fejléccel készül), a platform jutalékot (application fee) von le. Visszatérítés is itt.
 * Itt készül a mobil PaymentSheet PaymentIntent-je is.
 */
final class StripePayments
{
    /** A mobil PaymentSheet PaymentIntent-jének metaadat-típusa (a Checkoutos fizetés PaymentIntent-je más típust visel). */
    public const TYPE_DEPOSIT_INTENT = 'appointment_deposit_intent';

    private const NOT_CONFIGURED = 'Stripe nincs konfigurálva (STRIPE_SECRET hiányzik).';
    private const NOT_CONNECTED = 'Ez a vállalkozás még nem kötötte össze a Stripe-fiókját, ezért online fizetés jelenleg nem fogadható.';

    public function __construct(
        private readonly StripeClient $stripe,
        private readonly StripeConnect $connect,
        private readonly BusinessRepository $businesses,
        private readonly BusinessMapper $mapper,
        private readonly Connection $db,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
    ) {
    }

    /**
     * Checkout Session a foglalás előlegéhez vagy teljes előre fizetéséhez (direct charge).
     *
     * @param array<string, mixed> $appointment
     *
     * @return array{url: ?string, session_id: ?string, error: ?string}
     */
    public function createAppointmentCheckout(array $appointment, int $amountHuf, ?string $returnHost = null): array
    {
        if (!$this->stripe->isConfigured()) {
            return ['url' => null, 'session_id' => null, 'error' => self::NOT_CONFIGURED];
        }
        $business = $this->businesses->find((int) $appointment['business_id']);
        if ($business === null || !$this->mapper->canAcceptOnlinePayments($business)) {
            return ['url' => null, 'session_id' => null, 'error' => self::NOT_CONNECTED];
        }
        try {
            $email = $appointment['customer_id'] === null ? null : ($this->db->fetchOne('SELECT email FROM customers WHERE id = ?', [$appointment['customer_id']]) ?: null);
            $service = $this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$appointment['service_id']]) ?: '';
            $metadata = ['appointment_id' => (string) $appointment['id'], 'type' => 'appointment_deposit'];
            $session = $this->stripe->post('/v1/checkout/sessions', [
                'mode' => 'payment', 'payment_method_types' => ['card'], 'customer_email' => $email,
                'line_items' => [['price_data' => [
                    'currency' => 'huf', 'unit_amount' => $amountHuf * 100,
                    'product_data' => ['name' => $service . ' – ' . $business->getName(), 'description' => (new \DateTimeImmutable($appointment['starts_at']))->format('Y. m. d. H:i')],
                ], 'quantity' => 1]],
                'payment_intent_data' => ['application_fee_amount' => $this->connect->calculatePlatformFee($amountHuf) * 100, 'metadata' => $metadata],
                'metadata' => $metadata,
                'success_url' => $this->manageUrl($appointment, 'success', $returnHost) . '&session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => $this->manageUrl($appointment, 'cancelled', $returnHost),
            ], $business->getStripeAccountId());

            return ['url' => $session['url'] ?? null, 'session_id' => $session['id'] ?? null, 'error' => null];
        } catch (\Throwable $e) {
            $this->logger->error('Stripe checkout session létrehozási hiba', ['exception' => $e]);

            return ['url' => null, 'session_id' => null, 'error' => 'Nem sikerült elindítani a fizetést. Próbáld újra.'];
        }
    }

    /**
     * Bérlet / ajándékutalvány vásárlásának Checkout Session-je; hibánál kivétel.
     *
     * @param array<string, mixed> $pass
     *
     * @return array{url: string, session_id: string}
     */
    public function createPassCheckout(array $pass): array
    {
        if (!$this->stripe->isConfigured()) {
            throw new \RuntimeException(self::NOT_CONFIGURED);
        }
        $business = $this->businesses->find((int) $pass['business_id']);
        if ($business === null || !$this->mapper->canAcceptOnlinePayments($business)) {
            throw new \RuntimeException(self::NOT_CONNECTED);
        }
        $type = $this->db->fetchAssociative('SELECT * FROM pass_types WHERE id = ?', [$pass['pass_type_id']]) ?: throw new \RuntimeException('Ismeretlen konstrukció.');
        $amount = (int) $type['price_huf'];
        $metadata = ['type' => 'pass_purchase', 'customer_pass_id' => (string) $pass['id']];
        $front = rtrim($this->frontendUrl, '/') . '/booking/' . rawurlencode((string) $business->getSlug());
        $session = $this->stripe->post('/v1/checkout/sessions', [
            'mode' => 'payment', 'payment_method_types' => ['card'], 'customer_email' => $pass['purchaser_email'],
            'line_items' => [['price_data' => ['currency' => 'huf', 'unit_amount' => $amount * 100, 'product_data' => ['name' => $type['name'] . ' – ' . $business->getName()]], 'quantity' => 1]],
            'payment_intent_data' => ['application_fee_amount' => $this->connect->calculatePlatformFee($amount) * 100, 'metadata' => $metadata],
            'metadata' => $metadata,
            'success_url' => rtrim($this->frontendUrl, '/') . '/utalvany/' . $pass['uuid'] . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $front,
        ], $business->getStripeAccountId());

        return ['url' => (string) ($session['url'] ?? ''), 'session_id' => (string) ($session['id'] ?? '')];
    }

    /**
     * PaymentIntent a foglalás előlegéhez a mobil PaymentSheet-hez (direct charge, mint a Checkoutnál): a PaymentSheet a vállalkozó
     * Connect-fiókjával (stripeAccount) és a visszaadott client_secret-tel nyílik meg. Kártya és a tárcák (Apple Pay / Google Pay) az
     * automatikus fizetési módokkal érhetők el. A kifizetést a webhook (`payment_intent.succeeded`) vagy az app visszaigazolása rögzíti.
     *
     * @param array<string, mixed> $appointment
     *
     * @return array{client_secret: ?string, intent_id: ?string, account_id: ?string, error: ?string}
     */
    public function createAppointmentPaymentIntent(array $appointment, int $amountHuf): array
    {
        $none = ['client_secret' => null, 'intent_id' => null, 'account_id' => null];
        if (!$this->stripe->isConfigured()) {
            return $none + ['error' => self::NOT_CONFIGURED];
        }
        $business = $this->businesses->find((int) $appointment['business_id']);
        if ($business === null || !$this->mapper->canAcceptOnlinePayments($business)) {
            return $none + ['error' => self::NOT_CONNECTED];
        }
        try {
            $email = $appointment['customer_id'] === null ? null : ($this->db->fetchOne('SELECT email FROM customers WHERE id = ?', [$appointment['customer_id']]) ?: null);
            $form = [
                // A Stripe-nak fillérben kell átadni (a HUF kéttizedes pénznem).
                'amount' => $amountHuf * 100, 'currency' => 'huf', 'automatic_payment_methods' => ['enabled' => 'true'],
                'application_fee_amount' => $this->connect->calculatePlatformFee($amountHuf) * 100,
                'metadata' => ['appointment_id' => (string) $appointment['id'], 'type' => self::TYPE_DEPOSIT_INTENT],
            ];
            if ($email !== null && $email !== '') {
                $form['receipt_email'] = $email;
            }
            $intent = $this->stripe->post('/v1/payment_intents', $form, $business->getStripeAccountId());

            return ['client_secret' => $intent['client_secret'] ?? null, 'intent_id' => $intent['id'] ?? null, 'account_id' => $business->getStripeAccountId(), 'error' => null];
        } catch (\Throwable $e) {
            $this->logger->error('Stripe PaymentIntent létrehozási hiba', ['exception' => $e]);

            return $none + ['error' => 'Nem sikerült elindítani a fizetést. Próbáld újra.'];
        }
    }

    /** Egy PaymentIntent a vállalkozó Connect-fiókján; null, ha nem érhető el. @return array<string, mixed>|null */
    public function retrievePaymentIntent(string $intentId, int $businessId): ?array
    {
        if (!$this->stripe->isConfigured()) {
            return null;
        }
        try {
            $account = $this->db->fetchOne('SELECT stripe_account_id FROM businesses WHERE id = ?', [$businessId]);

            return $account ? $this->stripe->get('/v1/payment_intents/' . rawurlencode($intentId), null, (string) $account) : null;
        } catch (\Throwable $e) {
            $this->logger->error('Stripe PaymentIntent lekérdezési hiba', ['exception' => $e]);

            return null;
        }
    }

    /** Egy Checkout Session lekérdezése a vállalkozó Connect-fiókjáról (a visszatéréskor a tényleges fizetés ellenőrzéséhez). @return array<string, mixed>|null */
    public function retrieveCheckoutSession(string $sessionId, int $businessId): ?array
    {
        if (!$this->stripe->isConfigured()) {
            return null;
        }
        try {
            $account = $this->db->fetchOne('SELECT stripe_account_id FROM businesses WHERE id = ?', [$businessId]);
            if (!$account) {
                return null;
            }

            return $this->stripe->get('/v1/checkout/sessions/' . rawurlencode($sessionId), null, (string) $account);
        } catch (\Throwable $e) {
            $this->logger->error('Stripe checkout session lekérdezési hiba', ['exception' => $e]);

            return null;
        }
    }

    /**
     * Visszatérítés egy kifizetett foglalásra (null összeg = a teljes befizetett). Direct charge volt, ezért a vállalkozó fiókján
     * készül a visszatérítés, és a platform jutalékát is vissza kell adni.
     *
     * @param array<string, mixed> $appointment
     */
    public function refundAppointmentPayment(array $appointment, ?int $amountHuf = null): bool
    {
        if (!$this->stripe->isConfigured() || ($appointment['stripe_payment_intent_id'] ?? '') === '') {
            return false;
        }
        try {
            $account = $this->db->fetchOne('SELECT stripe_account_id FROM businesses WHERE id = ?', [$appointment['business_id']]);
            if (!$account) {
                return false;
            }
            $this->stripe->post('/v1/refunds', [
                'payment_intent' => $appointment['stripe_payment_intent_id'], 'refund_application_fee' => true,
                'amount' => $amountHuf === null ? null : $amountHuf * 100,
            ], (string) $account);

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Stripe visszatérítési hiba (appointment {id})', ['id' => $appointment['id'], 'exception' => $e]);

            return false;
        }
    }

    /** A foglalás-kezelő oldal címe a fizetés állapotával (és az esetleges beágyazó hosttal). @param array<string, mixed> $appointment */
    private function manageUrl(array $appointment, string $payment, ?string $returnHost): string
    {
        $url = rtrim($this->frontendUrl, '/') . '/booking/manage/' . rawurlencode((string) ($appointment['manage_token'] ?? '')) . '?payment=' . $payment;

        return $returnHost !== null && $returnHost !== '' ? $url . '&host=' . rawurlencode($returnHost) : $url;
    }
}
