<?php

declare(strict_types=1);

namespace App\Invoicing;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Az előfizetési díj számlázása a vállalkozás felé: a Kalenda üzemeltetője számláz a vállalkozásnak a PLATFORM saját Billingo-fiókjából –
 * nem keverendő a vállalkozó-saját számlázással. A Stripe `invoice.payment_succeeded` eseménye indítja; a Stripe-számla azonosítója
 * idempotenciát ad (a webhook „legalább egyszer” kézbesít).
 */
final class PlatformInvoicing
{
    public function __construct(
        private readonly Connection $db,
        private readonly BillingoClient $billingo,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.billingo_platform_api_key%')] private readonly ?string $apiKey,
        #[Autowire('%app.billingo_platform_block_id%')] private readonly ?string $blockId,
        #[Autowire('%app.billingo_platform_vat%')] private readonly string $vat,
    ) {
    }

    /**
     * Számla kiállítása; hibánál kivétel (a webhook 500-zal válaszol, a Stripe újrapróbálja).
     */
    public function issue(int $businessId, string $plan, int $amountHuf, string $stripeInvoiceId): void
    {
        // Idempotencia: ez véd a duplikált számla ellen, ha a Stripe többször kézbesíti ugyanazt az eseményt.
        if ($this->db->fetchOne('SELECT 1 FROM platform_invoices WHERE stripe_invoice_id = ? LIMIT 1', [$stripeInvoiceId]) !== false) {
            return;
        }
        if ($this->apiKey === null || trim($this->apiKey) === '' || $this->blockId === null || trim($this->blockId) === '') {
            $this->logger->info('Platform Billingo nincs konfigurálva – előfizetési számla kihagyva (business #{id}).', ['id' => $businessId]);

            return;
        }
        $business = $this->db->fetchAssociative('SELECT * FROM businesses WHERE id = ?', [$businessId]);
        if ($business === false) {
            return;
        }
        try {
            $partnerId = $business['billingo_platform_partner_id'] === null ? null : (int) $business['billingo_platform_partner_id'];
            if ($partnerId === null) {
                $partnerId = $this->billingo->createPlatformPartner($this->apiKey, $business);
                $this->db->update('businesses', ['billingo_platform_partner_id' => $partnerId, 'updated_at' => $this->stamp()], ['id' => $businessId]);
            }
            $planLabel = match ($plan) {
                'basic' => 'Basic', 'professional' => 'Professional',
                default => $plan === '' ? $plan : mb_strtoupper(mb_substr($plan, 0, 1)) . mb_substr($plan, 1),
            };
            $today = $this->clock->now();
            $date = $today->format('Y-m-d');
            $document = $this->billingo->createPlatformDocument($this->apiKey, [
                'partner_id' => $partnerId, 'block_id' => (int) trim($this->blockId), 'type' => 'invoice', 'fulfillment_date' => $date, 'due_date' => $date,
                'payment_method' => 'online_bankcard', 'language' => 'hu', 'currency' => 'HUF', 'electronic' => true, 'paid_date' => $date,
                'items' => [[
                    'name' => 'Kalenda előfizetés – ' . $planLabel . ' csomag (' . $today->format('Y. m.') . ')', 'unit_price' => $amountHuf, 'unit_price_type' => 'gross',
                    'quantity' => 1, 'unit' => 'hónap', 'vat' => $this->vat,
                ]],
            ], 'Nem sikerült kiállítani az előfizetési számlát');
            $subscriptionId = $this->db->fetchOne('SELECT id FROM subscriptions WHERE business_id = ? ORDER BY id DESC LIMIT 1', [$businessId]);
            $this->db->insert('platform_invoices', [
                'business_id' => $businessId, 'subscription_id' => $subscriptionId === false ? null : $subscriptionId, 'plan' => $plan, 'amount_huf' => $amountHuf,
                'stripe_invoice_id' => $stripeInvoiceId, 'billingo_document_id' => $document['document_id'], 'billingo_invoice_number' => $document['number'] === '' ? null : $document['number'],
                'created_at' => $this->stamp(), 'updated_at' => $this->stamp(),
            ]);
            $this->logger->info('Előfizetési számla kiállítva: {number} (business #{id}, {amount} Ft).', ['number' => $document['number'], 'id' => $businessId, 'amount' => $amountHuf]);
        } catch (\Throwable $e) {
            $this->logger->error('Platform-számlázási hiba (business #{id}): {message}', ['id' => $businessId, 'message' => $e->getMessage()]);
            throw $e;
        }
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
