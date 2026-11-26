<?php

declare(strict_types=1);

namespace App\Payments;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stripe Connect (Express, Managed Risk): a vállalkozó fiókja, amelyre az ügyfél közvetlenül fizet (direct charge), a platform
 * jutalékot (application fee) von le. A veszteségeket (visszaterhelés, negatív egyenleg) a Stripe viseli.
 */
final class StripeConnect
{
    private const NOT_CONFIGURED = 'Stripe nincs konfigurálva (STRIPE_SECRET hiányzik).';
    /** Az Express Dashboard + Managed Risk kombináció (losses_collector=stripe) public preview, preview API-verziót kér. */
    private const ACCOUNT_CREATE_API_VERSION = '2026-09-30.preview';

    public function __construct(
        private readonly StripeClient $stripe,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%app.stripe_platform_fee_percent%')] private readonly float $platformFeePercent,
    ) {
    }

    /** Meglévő Connect-fiók, vagy új Express fiók a vállalkozáshoz (onboardingot nem indít). @param array<string, mixed> $business */
    public function getOrCreateAccount(array $business): ?string
    {
        if (!$this->stripe->isConfigured()) {
            return null;
        }
        if (($business['stripe_account_id'] ?? '') !== '') {
            return (string) $business['stripe_account_id'];
        }
        try {
            $account = $this->stripe->postJson('/v2/core/accounts', [
                'contact_email' => $business['email'], 'display_name' => $business['name'], 'dashboard' => 'express',
                'defaults' => ['responsibilities' => ['fees_collector' => 'stripe', 'losses_collector' => 'stripe']],
                'identity' => ['country' => 'hu', 'entity_type' => 'individual'],
                'configuration' => ['merchant' => ['capabilities' => ['card_payments' => ['requested' => true]]]],
                'metadata' => ['business_id' => (string) $business['id']],
            ], self::ACCOUNT_CREATE_API_VERSION);
            $id = (string) ($account['id'] ?? '');
            if ($id === '') {
                return null;
            }
            $this->db->update('businesses', ['stripe_account_id' => $id, 'updated_at' => $this->stamp()], ['id' => $business['id']]);

            return $id;
        } catch (\Throwable $e) {
            $this->logger->error('Stripe Connect fiók létrehozási hiba (business {id})', ['id' => $business['id'], 'exception' => $e]);

            return null;
        }
    }

    /** Stripe-hosztolt onboarding link – rövid életű, ezért mindig a hívás pillanatában készül. @param array<string, mixed> $business @return array{url: ?string, error: ?string} */
    public function createOnboardingLink(array $business): array
    {
        if (!$this->stripe->isConfigured()) {
            return ['url' => null, 'error' => self::NOT_CONFIGURED];
        }
        $accountId = $this->getOrCreateAccount($business);
        if ($accountId === null) {
            return ['url' => null, 'error' => 'Nem sikerült létrehozni a Stripe Connect fiókot.'];
        }
        try {
            $base = rtrim($this->frontendUrl, '/') . '/business/' . $business['id'] . '/payment-settings';
            $link = $this->stripe->postJson('/v2/core/account_links', [
                'account' => $accountId,
                'use_case' => ['type' => 'account_onboarding', 'account_onboarding' => [
                    'configurations' => ['merchant'], 'refresh_url' => $base . '?stripe=refresh', 'return_url' => $base . '?stripe=return',
                ]],
            ]);

            return ['url' => $link['url'] ?? null, 'error' => null];
        } catch (\Throwable $e) {
            $this->logger->error('Stripe Connect onboarding link hiba (business {id})', ['id' => $business['id'], 'exception' => $e]);

            return ['url' => null, 'error' => 'Nem sikerült elindítani a Stripe-regisztrációt.'];
        }
    }

    /** Express Dashboard bejelentkező link – csak befejezett onboarding után használható. @param array<string, mixed> $business @return array{url: ?string, error: ?string} */
    public function createExpressDashboardLink(array $business): array
    {
        if (!$this->stripe->isConfigured() || ($business['stripe_account_id'] ?? '') === '') {
            return ['url' => null, 'error' => 'Nincs Stripe-fiók a vállalkozáshoz.'];
        }
        try {
            $link = $this->stripe->post('/v1/accounts/' . $business['stripe_account_id'] . '/login_links');

            return ['url' => $link['url'] ?? null, 'error' => null];
        } catch (\Throwable $e) {
            $this->logger->error('Stripe Express dashboard link hiba (business {id})', ['id' => $business['id'], 'exception' => $e]);

            return ['url' => null, 'error' => 'Nem sikerült megnyitni a Stripe irányítópultot.'];
        }
    }

    /** A Connect-fiók állapotának helyi szinkronja (a return_url és az account.updated webhook is ezt hívja). @param array<string, mixed> $business */
    public function syncAccountStatus(array $business): void
    {
        if (!$this->stripe->isConfigured() || ($business['stripe_account_id'] ?? '') === '') {
            return;
        }
        try {
            $account = $this->stripe->getRaw('/v2/core/accounts/' . $business['stripe_account_id'] . '?include=configuration.merchant&include=requirements');
            $openRequirements = count($account['requirements']['entries'] ?? []) > 0;
            $cardPayments = ($account['configuration']['merchant']['capabilities']['card_payments']['status'] ?? null) === 'active';
            $this->db->update('businesses', [
                'stripe_details_submitted' => (int) !$openRequirements, 'stripe_charges_enabled' => (int) $cardPayments,
                'stripe_payouts_enabled' => (int) ($cardPayments && $this->payoutsEnabled((string) $business['stripe_account_id'])),
                'updated_at' => $this->stamp(),
            ], ['id' => $business['id']]);
        } catch (\Throwable $e) {
            $this->logger->error('Stripe Connect állapot-lekérdezési hiba (business {id})', ['id' => $business['id'], 'exception' => $e]);
        }
    }

    /** A platform jutaléka forintban (a HUF a Stripe-nak csak a hívásban „×100”). */
    public function calculatePlatformFee(int $amountHuf): int
    {
        return (int) round($amountHuf * $this->platformFeePercent / 100);
    }

    public function platformFeePercent(): float
    {
        return $this->platformFeePercent;
    }

    private function payoutsEnabled(string $accountId): bool
    {
        try {
            return (bool) ($this->stripe->get('/v1/accounts/' . $accountId)['payouts_enabled'] ?? true);
        } catch (\Throwable) {
            return true;
        }
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
