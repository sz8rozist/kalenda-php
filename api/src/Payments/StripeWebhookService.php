<?php

declare(strict_types=1);

namespace App\Payments;

use App\Invoicing\PlatformInvoicing;
use App\Passes\PassSales;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Stripe webhook-események feldolgozása (szerver-szerver, nincs auth – az aláírás a hitelesítés). A HITELES forrás: akkor is
 * megerősíti a fizetést, ha az ügyfél a Checkout után nem jutott vissza a success_url-re. Ide tartozik a platform előfizetés (Stripe
 * Billing) életciklusa is; a mobil PaymentSheet PaymentIntent-jét is itt rögzítjük.
 */
final class StripeWebhookService
{
    public function __construct(
        private readonly PaymentConfirmation $confirmation,
        private readonly PassSales $passSales,
        private readonly SubscriptionService $subscriptions,
        private readonly PlatformInvoicing $platformInvoicing,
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
            'customer.subscription.created', 'customer.subscription.updated' => $this->subscriptionUpdated($data),
            'customer.subscription.deleted' => $this->subscriptionDeleted($data),
            'invoice.payment_failed' => $this->paymentFailed($data),
            'invoice.payment_succeeded' => $this->subscriptionInvoicePaid($data),
            'checkout.session.completed' => $this->checkoutSessionCompleted($data),
            'account.updated' => $this->connectAccountUpdated($data),
            'payment_intent.succeeded' => $this->paymentIntentSucceeded($data),
            default => $this->logger->info('Unhandled Stripe event: {type}', ['type' => $type]),
        };
    }

    /**
     * A mobil PaymentSheet előlege (a Checkoutos fizetés a checkout.session.completed-ben érkezik; az ahhoz tartozó PaymentIntent más
     * „type” metaadatot visel, ezért itt nem számít). Ugyanaz az idempotens pont, mint a visszaigazolásnál.
     *
     * @param array<string, mixed> $intent
     */
    private function paymentIntentSucceeded(array $intent): void
    {
        if (PaymentConfirmation::text($intent['metadata']['type'] ?? null) !== StripePayments::TYPE_DEPOSIT_INTENT) {
            return;
        }
        $id = self::parseId(PaymentConfirmation::text($intent['metadata']['appointment_id'] ?? null));
        if ($id === null) {
            $this->logger->warning('Stripe webhook: appointment_id nem található a PaymentIntent metaadatban ({id}).', ['id' => $intent['id'] ?? '']);

            return;
        }
        $this->confirmation->markAppointmentPaidByIntent($id, (string) ($intent['id'] ?? ''));
    }

    /** A checkout.session.completed többféle dolgot jelenthet – a metadata „type”-ja különbözteti meg. @param array<string, mixed> $session */
    private function checkoutSessionCompleted(array $session): void
    {
        $type = PaymentConfirmation::text($session['metadata']['type'] ?? null);
        if ($type === 'subscription') {
            $this->subscriptionCheckoutCompleted($session);

            return;
        }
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
    }

    /**
     * Vállalkozói előfizetés checkout-jának lezárása: itt kötjük össze először az előfizetés-sort a Stripe-on létrejött előfizetéssel. A
     * customer.subscription.updated ugyanerre a sorra érkezik és kiegészíti – a két handler idempotens.
     *
     * @param array<string, mixed> $session
     */
    private function subscriptionCheckoutCompleted(array $session): void
    {
        $plan = PaymentConfirmation::text($session['metadata']['plan'] ?? null);
        $businessId = self::parseId(PaymentConfirmation::text($session['metadata']['business_id'] ?? null));
        if ($businessId === null || $plan === null || $plan === '' || $this->db->fetchOne('SELECT 1 FROM businesses WHERE id = ?', [$businessId]) === false) {
            $this->logger->warning('Stripe webhook: hiányzó business_id/plan az előfizetés-checkout metaadatban ({id}).', ['id' => $session['id'] ?? '']);

            return;
        }
        $this->subscriptions->applyCheckout($businessId, $session);
    }

    /** @param array<string, mixed> $stripeSubscription */
    private function subscriptionUpdated(array $stripeSubscription): void
    {
        $row = $this->bySubscriptionId(SubscriptionService::objectId($stripeSubscription['id'] ?? null));
        if ($row === null) {
            return;
        }
        $values = ['status' => ($stripeSubscription['status'] ?? null) === 'active' ? 'active' : 'past_due', 'updated_at' => $this->stamp()];
        // Az újabb API-verziókban a periódus-vég a tételeken van, nem az előfizetésen.
        $periodEnd = $stripeSubscription['current_period_end'] ?? $stripeSubscription['items']['data'][0]['current_period_end'] ?? null;
        if (is_numeric($periodEnd)) {
            $values['current_period_end'] = (new \DateTimeImmutable('@' . (int) $periodEnd))->setTimezone($this->clock->now()->getTimezone())->format('Y-m-d');
        }
        $this->db->update('subscriptions', $values, ['id' => $row['id']]);
    }

    /** @param array<string, mixed> $stripeSubscription */
    private function subscriptionDeleted(array $stripeSubscription): void
    {
        $row = $this->bySubscriptionId(SubscriptionService::objectId($stripeSubscription['id'] ?? null));
        if ($row !== null) {
            $this->db->update('subscriptions', ['status' => 'canceled', 'plan' => 'expired', 'updated_at' => $this->stamp()], ['id' => $row['id']]);
        }
    }

    /**
     * Előfizetési díj sikeres beszedése – ez (nem a checkout.session.completed) a helyes, egyszeri forrás a platform számlázásához: a
     * Stripe az első fizetésnél és minden havi megújulásnál is tüzeli.
     *
     * @param array<string, mixed> $invoice
     */
    private function subscriptionInvoicePaid(array $invoice): void
    {
        // Az előfizetés azonosítója az újabb API-verziókban a parent.subscription_details alatt van.
        $subscriptionId = SubscriptionService::objectId($invoice['subscription'] ?? null) ?? SubscriptionService::objectId($invoice['parent']['subscription_details']['subscription'] ?? null);
        if ($subscriptionId === null || $subscriptionId === '') {
            return; // nem előfizetéses számla
        }
        $row = $this->bySubscriptionId($subscriptionId);
        if ($row === null || $this->db->fetchOne('SELECT 1 FROM businesses WHERE id = ?', [$row['business_id']]) === false) {
            $this->logger->warning('Stripe webhook: subscription/business nem található az invoice.payment_succeeded eseményhez ({id}).', ['id' => $invoice['id'] ?? '']);

            return;
        }
        $amountPaid = (int) ($invoice['amount_paid'] ?? 0);
        // Próbaidőszak vagy kupon miatt 0 Ft-os számlánál nincs mit kiszámlázni.
        if ($amountPaid <= 0) {
            return;
        }
        // A HUF fizetéskor kéttizedes pénznem: az amount_paid fillérben érkezik.
        $this->platformInvoicing->issue((int) $row['business_id'], (string) $row['plan'], (int) round($amountPaid / 100), (string) ($invoice['id'] ?? ''));
    }

    /** @param array<string, mixed> $invoice */
    private function paymentFailed(array $invoice): void
    {
        $customerId = SubscriptionService::objectId($invoice['customer'] ?? null);
        $row = $customerId === null ? false : $this->db->fetchAssociative('SELECT * FROM subscriptions WHERE stripe_customer_id = ? ORDER BY id DESC LIMIT 1', [$customerId]);
        if ($row === false) {
            return;
        }
        $this->db->update('subscriptions', ['status' => 'past_due', 'updated_at' => $this->stamp()], ['id' => $row['id']]);
        $this->logger->warning('Payment failed for business: {id}', ['id' => $row['business_id']]);
    }

    /** @return array<string, mixed>|null */
    private function bySubscriptionId(?string $id): ?array
    {
        $row = $id === null ? false : $this->db->fetchAssociative('SELECT * FROM subscriptions WHERE stripe_subscription_id = ? ORDER BY id DESC LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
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
