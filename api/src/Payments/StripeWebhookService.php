<?php

declare(strict_types=1);

namespace App\Payments;

use App\Passes\PassSales;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Stripe webhook-események feldolgozása (szerver-szerver, nincs auth – az aláírás a hitelesítés). A HITELES forrás: akkor is
 * megerősíti a fizetést, ha az ügyfél a Checkout után nem jutott vissza a success_url-re. A platform előfizetés (Stripe Billing)
 * eseményei és a mobil PaymentIntent a 6. fázisban kapcsolódnak be.
 */
final class StripeWebhookService
{
    public function __construct(
        private readonly PaymentConfirmation $confirmation,
        private readonly PassSales $passSales,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param array<string, mixed> $event */
    public function handle(array $event): void
    {
        $type = PaymentConfirmation::text($event['type'] ?? null) ?? '';
        $data = $event['data']['object'] ?? [];
        match ($type) {
            'checkout.session.completed' => $this->checkoutSessionCompleted($data),
            'account.updated' => $this->connectAccountUpdated($data),
            default => $this->logger->info('Unhandled Stripe event: {type}', ['type' => $type]),
        };
    }

    /** A checkout.session.completed többféle dolgot jelenthet – a metadata „type”-ja különbözteti meg. @param array<string, mixed> $session */
    private function checkoutSessionCompleted(array $session): void
    {
        $type = PaymentConfirmation::text($session['metadata']['type'] ?? null);
        if (($session['payment_status'] ?? null) !== 'paid') {
            return;
        }
        if ($type === 'appointment_deposit') {
            $id = self::parseId(PaymentConfirmation::text($session['metadata']['appointment_id'] ?? null));
            if ($id === null) {
                $this->logger->warning('Stripe webhook: appointment_id nem található a session metaadatban ({id}).', ['id' => $session['id'] ?? '']);

                return;
            }
            $this->confirmation->markAppointmentPaid($id, $session);
        } elseif ($type === 'pass_purchase') {
            $id = self::parseId(PaymentConfirmation::text($session['metadata']['customer_pass_id'] ?? null));
            $exists = $id !== null && $this->db->fetchOne('SELECT 1 FROM customer_passes WHERE id = ?', [$id]);
            if (!$exists) {
                $this->logger->warning('Stripe webhook: customer_pass_id nem található ({id}).', ['id' => $session['id'] ?? '']);

                return;
            }
            $this->passSales->markPaid((int) $id, 'online');
        }
        // Egyéb típus (pl. előfizetés) a 6. fázisban.
    }

    /** A Connect-fiók állapota változott – a megbízható, hosszú távú forrás (a return_url csak UX-gyorsítás). @param array<string, mixed> $account */
    private function connectAccountUpdated(array $account): void
    {
        $accountId = PaymentConfirmation::text($account['id'] ?? null);
        if ($accountId === null) {
            return;
        }
        $this->db->update('businesses', [
            'stripe_details_submitted' => (int) (bool) ($account['details_submitted'] ?? false),
            'stripe_charges_enabled' => (int) (bool) ($account['charges_enabled'] ?? false),
            'stripe_payouts_enabled' => (int) (bool) ($account['payouts_enabled'] ?? false),
            'updated_at' => $this->clock->now()->format('Y-m-d H:i:s'),
        ], ['stripe_account_id' => $accountId]);
    }

    private static function parseId(?string $value): ?int
    {
        return $value !== null && ctype_digit($value) ? (int) $value : null;
    }
}
