<?php

declare(strict_types=1);

namespace App\Invoicing;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Billingo v3 API kliens (https://api.billingo.hu/v3) – nyers HTTP. A hitelesítés vállalkozásonkénti X-API-KEY fejléc: minden
 * vállalkozó a SAJÁT Billingo fiókjába számláz. Hiba esetén {@see InvoiceProviderException}.
 */
final class BillingoClient
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.billingo_api_base%')] private readonly string $base,
    ) {
    }

    /**
     * Bizonylattömbök – a kapcsolat-teszt is ez: ha jön lista, az API-kulcs érvényes.
     *
     * @return list<array{id: int, label: string, type: string}>
     */
    public function documentBlocks(string $apiKey): array
    {
        $json = $this->request('GET', '/v3/document-blocks?per_page=100', $apiKey, null, 'Nem sikerült lekérni a számlatömböket');
        $blocks = [];
        foreach ($json['data'] ?? [] as $b) {
            if (is_array($b)) {
                $blocks[] = [
                    'id' => (int) ($b['id'] ?? 0),
                    'label' => ($b['name'] ?? 'Számlatömb') . (($b['prefix'] ?? '') !== '' ? ' (' . $b['prefix'] . ')' : ''),
                    'type' => (string) ($b['type'] ?? 'invoice'),
                ];
            }
        }

        return $blocks;
    }

    /**
     * Bizonylat kiállítása. A $request: business (visszafejtett kulcsokkal), kind (invoice|receipt), customer, lines, paid_with,
     * deposit, advance_document_ids.
     *
     * @param array<string, mixed> $request
     *
     * @return array{document_id: int, number: string}
     */
    public function create(array $request, int $partnerId): array
    {
        $business = $request['business'];
        $apiKey = (string) $business['billingo_api_key'];
        $receipt = $request['kind'] === 'receipt';
        $today = $this->clock->now()->format('Y-m-d');
        $items = array_map(static fn (array $l) => [
            'name' => $l['name'], 'unit_price' => $l['gross_unit_price_huf'], 'unit_price_type' => 'gross',
            'quantity' => (float) $l['quantity'], 'unit' => $l['unit'],
            'vat' => ($l['vat'] ?? '') !== '' ? $l['vat'] : (($business['billingo_vat'] ?? '') !== '' ? $business['billingo_vat'] : 'AAM'),
        ], $request['lines']);

        if ($receipt) {
            return $this->createReceipt($request, $business, $apiKey, $partnerId, $items);
        }
        $payload = [];
        if (!empty($request['advance_document_ids']) && !$request['deposit']) {
            $payload['advance_invoice'] = $request['advance_document_ids'];
        }
        if ($request['paid_with'] !== null) {
            $payload['paid_date'] = $today;
        }
        $payload += [
            'partner_id' => $partnerId, 'block_id' => (int) ($business['billingo_block_id'] ?? 0),
            'type' => $request['deposit'] ? 'advance' : 'invoice', 'fulfillment_date' => $today, 'due_date' => $today,
            'payment_method' => $request['paid_with'] === null ? 'wire_transfer' : self::paymentMethodCode($request['paid_with']),
            'language' => 'hu', 'currency' => 'HUF', 'electronic' => true, 'items' => $items,
        ];

        return $this->postDocument($apiKey, '/v3/documents', $payload, 'Nem sikerült kiállítani a számlát', (bool) $business['billingo_auto_send']);
    }

    /**
     * Nyugta: a Billingo a nyugtát külön végponton (POST /documents/receipt) fogadja. A nyugtán nincs teljesítés / határidő / nyelv;
     * a fizetési mód kötelező (a nyugta mindig kifizetett).
     *
     * @param array<string, mixed>       $request
     * @param array<string, mixed>       $business
     * @param list<array<string, mixed>> $items
     *
     * @return array{document_id: int, number: string}
     */
    private function createReceipt(array $request, array $business, string $apiKey, int $partnerId, array $items): array
    {
        if ((int) ($business['billingo_receipt_block_id'] ?? 0) === 0) {
            throw new InvoiceProviderException('Nyugta kiállításához válassz nyugtatömböt a Számlázás beállításainál (a számlatömb nyugtához nem használható).');
        }
        $email = (string) ($request['customer']['email'] ?? '');
        $payload = [
            'partner_id' => $partnerId, 'block_id' => (int) $business['billingo_receipt_block_id'], 'type' => 'receipt',
            'payment_method' => $request['paid_with'] === null ? 'cash' : self::paymentMethodCode($request['paid_with']), 'currency' => 'HUF',
        ] + ($email !== '' ? ['emails' => [$email], 'electronic' => true] : ['electronic' => false]);
        // A nyugtán a tétel-egységár alapból bruttó, nincs unit_price_type.
        $payload['items'] = array_map(static function (array $i): array {
            unset($i['unit_price_type']);

            return $i;
        }, $items);

        return $this->postDocument($apiKey, '/v3/documents/receipt', $payload, 'Nem sikerült kiállítani a nyugtát', (bool) $business['billingo_auto_send']);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{document_id: int, number: string}
     */
    private function postDocument(string $apiKey, string $path, array $payload, string $context, bool $send): array
    {
        $json = $this->request('POST', $path, $apiKey, $payload, $context);
        $documentId = (int) ($json['id'] ?? 0);
        $number = (string) ($json['invoice_number'] ?? $json['receipt_number'] ?? $json['document_number'] ?? $json['number'] ?? '');
        if ($send) {
            try {
                $this->request('POST', '/v3/documents/' . $documentId . '/send', $apiKey, null, 'Küldés');
            } catch (\Throwable) {
                $this->logger->warning('Billingo: a számla elkészült, de a kiküldés nem sikerült (dokumentum: {id}).', ['id' => $documentId]);
            }
        }

        return ['document_id' => $documentId, 'number' => $number];
    }

    /**
     * Vevő (partner) létrehozása a vállalkozó Billingo fiókjában.
     *
     * @param array<string, mixed> $customer
     */
    public function createPartner(string $apiKey, array $customer): int
    {
        $body = [
            'name' => $customer['name'], 'emails' => ($customer['email'] ?? '') !== '' ? [$customer['email']] : [],
            'address' => [
                'country_code' => 'HU', 'post_code' => ($customer['post_code'] ?? '') !== '' ? $customer['post_code'] : '0000',
                'city' => ($customer['city'] ?? '') !== '' ? $customer['city'] : '--', 'address' => ($customer['address'] ?? '') !== '' ? $customer['address'] : '--',
            ],
        ];
        if (($customer['phone'] ?? '') !== '') {
            $body['phone'] = $customer['phone'];
        }
        if (($customer['tax_number'] ?? '') !== '') {
            $body['taxcode'] = $customer['tax_number'];
        }
        $json = $this->request('POST', '/v3/partners', $apiKey, $body, 'Nem sikerült létrehozni a vevőt a Billingoban');
        if (!isset($json['id'])) {
            throw new InvoiceProviderException('A Billingo válaszából hiányzik a(z) id mező.');
        }

        return (int) $json['id'];
    }

    /** Sztornó (POST /documents/{id}/cancel): a sztornó bizonylat sorszámát tároljuk. @param array<string, mixed> $business @return array{document_id: ?int, number: string} */
    public function cancel(array $business, int $externalId): array
    {
        $json = $this->request('POST', '/v3/documents/' . $externalId . '/cancel', (string) $business['billingo_api_key'], null, 'Nem sikerült sztornózni a bizonylatot');

        return ['document_id' => isset($json['id']) ? (int) $json['id'] : null, 'number' => (string) ($json['invoice_number'] ?? $json['receipt_number'] ?? $json['document_number'] ?? '')];
    }

    /** Nyilvános (bejelentkezés nélkül megnyitható) PDF-link egy bizonylathoz. @param array<string, mixed> $business */
    public function publicUrl(array $business, int $externalId): string
    {
        $json = $this->request('GET', '/v3/documents/' . $externalId . '/public-url', (string) $business['billingo_api_key'], null, 'Nem sikerült lekérni a bizonylat letöltési linkjét');
        $url = (string) ($json['public_url'] ?? '');
        if ($url === '') {
            throw new InvoiceProviderException('A Billingo nem adott vissza letöltési linket.');
        }

        return $url;
    }

    /**
     * A bizonylat NAV (Online Számla) beküldési állapota (GET /documents/{id}/online-szamla).
     *
     * @param array<string, mixed> $business
     *
     * @return array{status: ?string, transaction_id: ?string, messages: list<string>}
     */
    public function onlineSzamlaStatus(array $business, int $externalId): array
    {
        $json = $this->request('GET', '/v3/documents/' . $externalId . '/online-szamla', (string) $business['billingo_api_key'], null, 'Nem sikerült lekérni a NAV-állapotot');
        $messages = [];
        foreach (is_array($json['messages'] ?? null) ? $json['messages'] : [] as $m) {
            if (is_array($m)) {
                $text = (string) ($m['human_readable_message'] ?? $m['validation_error_code'] ?? '');
                if (trim($text) !== '') {
                    $messages[] = $text;
                }
            }
        }

        return [
            'status' => isset($json['status']) ? (string) $json['status'] : null,
            'transaction_id' => isset($json['transaction_id']) ? (string) $json['transaction_id'] : null,
            'messages' => $messages,
        ];
    }

    /**
     * A vállalkozás mint partner a PLATFORM Billingo-fiókjában (az előfizetési díj számlázásához).
     *
     * @param array<string, mixed> $business
     */
    public function createPlatformPartner(string $apiKey, array $business): int
    {
        $body = [
            'name' => $business['name'], 'emails' => trim((string) ($business['email'] ?? '')) !== '' ? [$business['email']] : [],
            'phone' => $business['phone'] ?? '',
            'address' => ['country_code' => 'HU', 'city' => $business['city'] ?? '', 'address' => $business['address'] ?? ''],
        ];
        $json = $this->request('POST', '/v3/partners', $apiKey, $body, 'Nem sikerült létrehozni a vállalkozást mint partnert a platform Billingo-fiókban');
        if (!isset($json['id'])) {
            throw new InvoiceProviderException('A Billingo válaszából hiányzik a(z) id mező.');
        }

        return (int) $json['id'];
    }

    /**
     * Bizonylat a platform Billingo-fiókjából (a vállalkozás mindig megkapja e-mailben).
     *
     * @param array<string, mixed> $payload
     *
     * @return array{document_id: int, number: string}
     */
    public function createPlatformDocument(string $apiKey, array $payload, string $context): array
    {
        return $this->postDocument($apiKey, '/v3/documents', $payload, $context, true);
    }

    /** Belső fizetési mód → Billingo PaymentMethod enum. */
    public static function paymentMethodCode(string $method): string
    {
        return match ($method) {
            'cash' => 'cash', 'card' => 'bankcard', 'transfer' => 'wire_transfer', 'other' => 'other', 'voucher' => 'utalvany',
            default => 'online_bankcard',
        };
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, string $apiKey, ?array $body, string $context): array
    {
        $options = ['headers' => ['X-API-KEY' => $apiKey, 'Accept' => 'application/json'], 'timeout' => 30];
        if ($body !== null) {
            $options['json'] = $body;
        }
        try {
            $response = $this->http->request($method, rtrim($this->base, '/') . $path, $options);
            $status = $response->getStatusCode();
            $text = $response->getContent(false);
        } catch (\Throwable $e) {
            throw new InvoiceProviderException($context . ': a Billingo nem érhető el (' . $e->getMessage() . ')', 0, $e);
        }
        $json = trim($text) === '' ? [] : (json_decode($text, true) ?? []);
        if ($status >= 200 && $status < 300) {
            return is_array($json) ? $json : [];
        }
        $detail = (string) ($json['message'] ?? '');
        $fields = [];
        array_walk_recursive($json['errors'] ?? [], static function ($v) use (&$fields): void {
            if (is_string($v)) {
                $fields[] = $v;
            }
        });
        $fields = implode(' ', $fields);
        if ($fields !== '') {
            $detail = $detail === '' ? $fields : $detail . ' (' . $fields . ')';
        }

        throw new InvoiceProviderException($context . ': ' . ($detail === '' ? 'HTTP ' . $status : $detail));
    }
}
