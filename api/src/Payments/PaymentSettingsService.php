<?php

declare(strict_types=1);

namespace App\Payments;

use App\Business\BusinessAccess;
use App\Dto\Request\PaymentSettingsRequest;
use App\Http\ApiException;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Online előleg / fizetés beállításai, és a vállalkozó Stripe Connect (Express) fiókjának összekötése – ezután az előleg /
 * bérletvásárlás pénze egyenesen a vállalkozó Stripe-fiókjába megy. Az onboarding a Stripe saját felületén zajlik: a kliens az
 * itt kapott URL-re navigál, a végén a Stripe a fizetési beállítások oldalra küldi vissza (?stripe=return | refresh), ahonnan a
 * kliens a sync végponttal frissíti az állapotot.
 */
final class PaymentSettingsService
{
    public function __construct(
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly StripeConnect $connect,
        private readonly StripeClient $stripe,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        #[Autowire('%app.online_payments_enabled%')] private readonly bool $platformOnlinePayments,
    ) {
    }

    /** @return array<string, mixed> */
    public function show(int $businessId): array
    {
        $this->access->owned($businessId);

        return $this->present($businessId);
    }

    /** @return array<string, mixed> */
    public function update(int $businessId, PaymentSettingsRequest $request): array
    {
        $this->access->owned($businessId);
        $row = $this->row($businessId);
        $type = (string) $request->depositType;
        if ($type === 'percentage' && $request->depositPercentage === null) {
            throw ApiException::field('deposit_percentage', 'A százalékos előleghez a százalék megadása kötelező.');
        }
        if ($type !== 'none' && !(bool) $row['online_payments_enabled']) {
            throw ApiException::field('deposit_type', 'Az online fizetés ki van kapcsolva – az előleg bekapcsolásához előbb kapcsold be.');
        }
        if ($type !== 'none' && (!$this->plans->billingIsLive() || !$this->canAccept($row))) {
            throw ApiException::field('deposit_type', $this->plans->billingIsLive()
                ? 'Az online előleg bekapcsolásához előbb kösd össze a Stripe-fiókodat.'
                : 'Az online előleg/fizetés jelenleg nem elérhető.');
        }
        $this->db->update('businesses', [
            'deposit_type' => $type, 'deposit_percentage' => $type === 'percentage' ? $request->depositPercentage : null,
            'refund_cutoff_hours' => $request->refundCutoffHours, 'updated_at' => $this->stamp(),
        ], ['id' => $businessId]);

        return $this->present($businessId);
    }

    /** @return array<string, mixed> */
    public function setOnlinePayments(int $businessId, bool $enabled): array
    {
        $this->access->owned($businessId);
        if ($enabled && !$this->platformOnlinePayments) {
            throw ApiException::field('online_payments_enabled', 'Az online fizetés jelenleg a teljes platformon ki van kapcsolva.');
        }
        $this->db->update('businesses', ['online_payments_enabled' => (int) $enabled, 'updated_at' => $this->stamp()], ['id' => $businessId]);

        return $this->present($businessId);
    }

    /** @return array{url: string} */
    public function onboardingLink(int $businessId): array
    {
        $this->access->owned($businessId);
        $this->ensureEnabled();
        if (!(bool) $this->row($businessId)['online_payments_enabled']) {
            throw ApiException::field('online_payments_enabled', 'Az online fizetés ki van kapcsolva – a Stripe-fiók összekötéséhez előbb kapcsold be.');
        }

        return $this->url($this->connect->createOnboardingLink($this->row($businessId)), 'Nem sikerült elindítani a Stripe-regisztrációt.');
    }

    /** @return array<string, bool> */
    public function sync(int $businessId): array
    {
        $this->access->owned($businessId);
        $this->ensureEnabled();
        $this->connect->syncAccountStatus($this->row($businessId));

        return $this->connectStatus($this->row($businessId));
    }

    /** Express Dashboard – itt látja a vállalkozó a kifizetéseit a Stripe-nál. @return array{url: string} */
    public function dashboardLink(int $businessId): array
    {
        $this->access->owned($businessId);
        $this->ensureEnabled();

        return $this->url($this->connect->createExpressDashboardLink($this->row($businessId)), 'Nem sikerült megnyitni a Stripe irányítópultot.');
    }

    /** @return array<string, mixed> */
    private function present(int $businessId): array
    {
        $row = $this->row($businessId);

        return [
            'deposit_type' => $row['deposit_type'] ?? 'none',
            'deposit_percentage' => $row['deposit_percentage'] === null ? null : (int) $row['deposit_percentage'],
            'refund_cutoff_hours' => (int) $row['refund_cutoff_hours'],
            'online_payments_available' => $this->plans->billingIsLive() && $this->stripe->isConfigured(),
            'online_payments_enabled' => (bool) $row['online_payments_enabled'],
            'platform_fee_percent' => $this->connect->platformFeePercent(),
            'stripe_connect' => $this->connectStatus($row),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, bool>
     */
    private function connectStatus(array $row): array
    {
        return [
            'connected' => ($row['stripe_account_id'] ?? '') !== '', 'charges_enabled' => (bool) $row['stripe_charges_enabled'],
            'payouts_enabled' => (bool) $row['stripe_payouts_enabled'], 'details_submitted' => (bool) $row['stripe_details_submitted'],
        ];
    }

    /** A vállalkozó kapcsolója ÉS a platform-kapcsoló, a fiók fogadhat pénzt (BusinessMapper::canAcceptOnlinePayments). @param array<string, mixed> $row */
    private function canAccept(array $row): bool
    {
        return (bool) $row['online_payments_enabled'] && $this->platformOnlinePayments && ($row['stripe_account_id'] ?? '') !== '' && (bool) $row['stripe_charges_enabled'];
    }

    /**
     * @param array{url: ?string, error: ?string} $result
     *
     * @return array{url: string}
     */
    private function url(array $result, string $fallback): array
    {
        if (($result['url'] ?? '') === '') {
            throw new ApiException(502, $result['error'] ?? $fallback);
        }

        return ['url' => (string) $result['url']];
    }

    private function ensureEnabled(): void
    {
        if (!$this->plans->billingIsLive()) {
            throw new ApiException(409, 'Az online fizetés jelenleg nem elérhető.');
        }
    }

    /** @return array<string, mixed> */
    private function row(int $businessId): array
    {
        return $this->db->fetchAssociative('SELECT * FROM businesses WHERE id = ?', [$businessId]) ?: [];
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
