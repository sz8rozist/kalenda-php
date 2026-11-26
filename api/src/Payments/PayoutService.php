<?php

declare(strict_types=1);

namespace App\Payments;

use App\Business\BusinessAccess;
use App\Http\ApiException;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Stripe-kifizetések egyeztetése: melyik banki jóváírás (payout) mely foglalások / bérletek online fizetéséből állt össze, mennyi volt
 * a levont díj, és van-e azonosítatlan tétel. A könyvelőnek ez köti össze a bankszámlakivonatot a bizonylatokkal. A lekérdezések a
 * vállalkozó Connect-fiókján futnak (Stripe-Account fejléc); a HUF összegek fillérben jönnek – 100-zal osztunk.
 */
final class PayoutService
{
    public function __construct(
        private readonly StripeClient $stripe,
        private readonly Connection $db,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * A bankszámlára érkezett Stripe-utalások; a $requested a részletezett kifizetés (alapértelmezés: a legutóbbi).
     *
     * @return array<string, mixed>
     */
    public function overview(int $businessId, ?string $requested): array
    {
        $business = $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'accounting_report');
        $account = (string) ($business->getStripeAccountId() ?? '');
        if ($account === '' || !$this->stripe->isConfigured()) {
            return ['connected' => false, 'payouts' => [], 'selected' => null, 'detail' => null];
        }
        try {
            $payouts = $this->payouts($account);
            $ids = array_column($payouts, 'id');
            $selected = $requested !== null && in_array($requested, $ids, true) ? $requested : ($ids[0] ?? null);

            return ['connected' => true, 'payouts' => $payouts, 'selected' => $selected, 'detail' => $selected === null ? null : $this->detail($businessId, $account, $selected)];
        } catch (\Throwable $e) {
            $this->logger->warning('Stripe-kifizetések lekérése sikertelen (business #{id}): {message}', ['id' => $businessId, 'message' => $e->getMessage(), 'exception' => $e]);
            throw new ApiException(502, 'A Stripe most nem érhető el, próbáld újra később.');
        }
    }

    /** @return list<array{id: string, amount_huf: int, status: string, arrival_date: string, created: string}> */
    private function payouts(string $account): array
    {
        $result = [];
        foreach ($this->stripe->get('/v1/payouts', ['limit' => 20], $account)['data'] ?? [] as $p) {
            $result[] = [
                'id' => (string) $p['id'], 'amount_huf' => self::huf($p['amount'] ?? 0), 'status' => (string) ($p['status'] ?? ''),
                'arrival_date' => $this->format($p['arrival_date'] ?? 0, 'Y-m-d'), 'created' => $this->format($p['created'] ?? 0, 'Y-m-d'),
            ];
        }

        return $result;
    }

    /** @return array{lines: list<array<string, mixed>>, totals: array<string, int>} */
    private function detail(int $businessId, string $account, string $payoutId): array
    {
        $transactions = [];
        foreach ($this->stripe->get('/v1/balance_transactions', ['payout' => $payoutId, 'limit' => 100, 'expand' => ['data.source']], $account)['data'] ?? [] as $t) {
            if (($t['type'] ?? '') === 'payout') {
                continue; // maga a kifizetés sora
            }
            $source = $t['source'] ?? null;
            $transactions[] = [
                'id' => (string) $t['id'], 'type' => (string) ($t['type'] ?? ''), 'amount_huf' => self::huf($t['amount'] ?? 0), 'fee_huf' => self::huf($t['fee'] ?? 0),
                'net_huf' => self::huf($t['net'] ?? 0), 'created' => $this->format($t['created'] ?? 0, 'Y-m-d H:i'),
                // Direct charge-nál a charge azonosítója (ch_/py_), régi destination charge-nál a platform-transzfer.
                'source_transfer' => is_array($source) ? ($source['source_transfer'] ?? $source['id'] ?? null) : null,
                'description' => $t['description'] ?? null,
            ];
        }
        $intents = $this->transferIntents(array_column($transactions, 'source_transfer'), $account);
        $lines = [];
        foreach ($transactions as $t) {
            $intent = $t['source_transfer'] === null ? null : ($intents[$t['source_transfer']] ?? null);
            $lines[] = $t + ['match' => $intent === null ? null : $this->match($businessId, $intent['payment_intent'], $intent['metadata'])];
        }

        return ['lines' => $lines, 'totals' => [
            'gross_huf' => (int) array_sum(array_column($lines, 'amount_huf')),
            'fee_huf' => (int) array_sum(array_column($lines, 'fee_huf')),
            'net_huf' => (int) array_sum(array_column($lines, 'net_huf')),
            'unmatched' => count(array_filter($lines, static fn (array $l) => $l['type'] === 'payment' && $l['match'] === null)),
        ]];
    }

    /**
     * Charge-okhoz (a vállalkozó fiókján) vagy platform-transzferekhez tartozó payment intent + metaadat.
     *
     * @param list<mixed> $transferIds
     *
     * @return array<string, array{payment_intent: ?string, metadata: array<string, string>}>
     */
    private function transferIntents(array $transferIds, string $account): array
    {
        $result = [];
        foreach (array_unique(array_filter($transferIds, static fn ($id) => is_string($id) && $id !== '')) as $id) {
            try {
                if (str_starts_with($id, 'ch_') || str_starts_with($id, 'py_')) {
                    $intent = $this->stripe->get('/v1/charges/' . $id, ['expand' => ['payment_intent']], $account)['payment_intent'] ?? null;
                } else {
                    $intent = $this->stripe->get('/v1/transfers/' . $id, ['expand' => ['source_transaction.payment_intent']])['source_transaction']['payment_intent'] ?? null;
                }
                $metadata = [];
                foreach (is_array($intent) ? ($intent['metadata'] ?? []) : [] as $k => $v) {
                    $metadata[(string) $k] = (string) $v;
                }
                $result[$id] = ['payment_intent' => is_array($intent) ? ($intent['id'] ?? null) : (is_string($intent) ? $intent : null), 'metadata' => $metadata];
            } catch (\Throwable $e) {
                $this->logger->warning('Stripe transzfer lekérése sikertelen ({id}): {message}', ['id' => $id, 'message' => $e->getMessage()]);
            }
        }

        return $result;
    }

    /**
     * Payment intent → foglalás vagy bérlet (csak a saját vállalkozásé).
     *
     * @param array<string, string> $metadata
     *
     * @return array<string, mixed>|null
     */
    private function match(int $businessId, ?string $paymentIntent, array $metadata): ?array
    {
        $appointment = $paymentIntent === null ? false : $this->db->fetchAssociative('SELECT * FROM appointments WHERE business_id = ? AND stripe_payment_intent_id = ?', [$businessId, $paymentIntent]);
        if ($appointment === false && ctype_digit($metadata['appointment_id'] ?? '')) {
            $appointment = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ? AND business_id = ?', [(int) $metadata['appointment_id'], $businessId]);
        }
        if ($appointment !== false) {
            $customer = $appointment['customer_id'] === null ? null : $this->db->fetchOne('SELECT name FROM customers WHERE id = ?', [$appointment['customer_id']]);
            $service = $appointment['service_id'] === null ? null : $this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$appointment['service_id']]);
            $number = $this->db->fetchOne(
                "SELECT number FROM appointment_invoices WHERE appointment_id = ? AND cancelled_at IS NULL AND (payment_method = 'online' OR payment_method IS NULL) ORDER BY id LIMIT 1",
                [$appointment['id']],
            );
            $label = trim(($customer ?: '') . ' – ' . ($service ?: 'foglalás'), ' –');

            return [
                'type' => 'appointment', 'id' => (int) $appointment['id'], 'label' => $label, 'date' => (new \DateTimeImmutable($appointment['starts_at']))->format('Y-m-d H:i'),
                'document_number' => $number === false || $number === null ? null : $number, 'refunded' => $appointment['payment_status'] === 'refunded',
            ];
        }
        if (ctype_digit($metadata['customer_pass_id'] ?? '')) {
            $pass = $this->db->fetchAssociative('SELECT * FROM customer_passes WHERE id = ? AND business_id = ?', [(int) $metadata['customer_pass_id'], $businessId]);
            if ($pass !== false) {
                $type = $this->db->fetchOne('SELECT name FROM pass_types WHERE id = ?', [$pass['pass_type_id']]);

                return [
                    'type' => 'pass', 'id' => (int) $pass['id'], 'label' => ($type ?: 'Bérlet') . ' (' . $pass['code'] . ')',
                    'date' => $pass['created_at'] === null ? null : (new \DateTimeImmutable($pass['created_at']))->format('Y-m-d H:i'),
                    'document_number' => $pass['billingo_invoice_number'], 'refunded' => false,
                ];
            }
        }

        return null;
    }

    private static function huf(mixed $minor): int
    {
        return (int) round(((int) $minor) / 100);
    }

    /** A PHP date() az app időzónájában formáz. */
    private function format(mixed $unix, string $format): string
    {
        return (new \DateTimeImmutable('@' . (int) $unix))->setTimezone($this->clock->now()->getTimezone())->format($format);
    }
}
