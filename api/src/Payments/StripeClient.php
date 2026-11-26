<?php

declare(strict_types=1);

namespace App\Payments;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Stripe REST kliens – nyers HTTP, SDK nélkül. A v1 végpontok form-kódolt kérést kapnak (a beágyazott tömbök a Stripe
 * „a[b][0]” jelölésével), a v2 (Connect-fiókok) JSON-t. A kérések az API-verzióra vannak rögzítve.
 */
final class StripeClient
{
    /** A Laravel oldalon használt stripe-php által rögzített API-verzió. */
    public const API_VERSION = '2026-06-24.dahlia';
    /** A webhook-aláírás megengedett időeltérése (mint a stripe-php-ban). */
    private const WEBHOOK_TOLERANCE_SECONDS = 300;

    public function __construct(
        private readonly HttpClientInterface $http,
        #[Autowire('%app.stripe_secret%')] private readonly ?string $secret,
        #[Autowire('%app.stripe_webhook_secret%')] private readonly ?string $webhookSecret,
        #[Autowire('%app.stripe_api_base%')] private readonly string $base,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->secret !== null && trim($this->secret) !== '' && $this->secret !== 'null';
    }

    /**
     * v1 GET; az account a Connect-fiók (Stripe-Account fejléc).
     *
     * @param array<string, mixed>|null $query
     *
     * @return array<string, mixed>
     */
    public function get(string $path, ?array $query = null, ?string $account = null): array
    {
        return $this->send('GET', $path . ($query ? '?' . self::encode($query) : ''), null, null, $account);
    }

    /**
     * v1 POST (form-kódolt).
     *
     * @param array<string, mixed>|null $form
     *
     * @return array<string, mixed>
     */
    public function post(string $path, ?array $form = null, ?string $account = null): array
    {
        return $this->send('POST', $path, self::encode($form ?? []), 'form', $account);
    }

    /**
     * v2 POST (JSON) a megadott (pl. preview) API-verzióval.
     *
     * @return array<string, mixed>
     */
    public function postJson(string $path, mixed $body, ?string $apiVersion = null): array
    {
        return $this->send('POST', $path, json_encode($body, JSON_THROW_ON_ERROR), 'json', null, $apiVersion);
    }

    /** v2 GET – a lekérdezés nyers (már kódolt) query string. @return array<string, mixed> */
    public function getRaw(string $pathAndQuery): array
    {
        return $this->send('GET', $pathAndQuery, null, null, null);
    }

    /** @return array<string, mixed> */
    private function send(string $method, string $pathAndQuery, ?string $body, ?string $kind, ?string $account, ?string $apiVersion = null): array
    {
        if (!$this->isConfigured()) {
            throw new StripeApiException('Stripe nincs konfigurálva (STRIPE_SECRET hiányzik).');
        }
        $headers = ['Authorization' => 'Bearer ' . $this->secret, 'Stripe-Version' => $apiVersion ?? self::API_VERSION];
        if ($account !== null) {
            $headers['Stripe-Account'] = $account;
        }
        if ($kind !== null) {
            $headers['Content-Type'] = $kind === 'json' ? 'application/json' : 'application/x-www-form-urlencoded';
        }

        try {
            $response = $this->http->request($method, rtrim($this->base, '/') . $pathAndQuery, ['headers' => $headers, 'body' => $body, 'timeout' => 30]);
            $status = $response->getStatusCode();
            $text = $response->getContent(false);
        } catch (\Throwable $e) {
            throw new StripeApiException('A Stripe nem érhető el: ' . $e->getMessage(), 0, $e);
        }
        $node = trim($text) === '' ? [] : (json_decode($text, true) ?? []);
        if ($status < 200 || $status >= 300) {
            throw new StripeApiException((string) ($node['error']['message'] ?? $node['message'] ?? 'HTTP ' . $status));
        }

        return $node;
    }

    /**
     * Form-kódolás: beágyazott szótárak és listák → a[b][0]=…
     *
     * @param array<string, mixed> $values
     */
    public static function encode(array $values): string
    {
        $pairs = [];
        foreach ($values as $key => $value) {
            self::flatten((string) $key, $value, $pairs);
        }

        return implode('&', $pairs);
    }

    /** @param list<string> $pairs */
    private static function flatten(string $key, mixed $value, array &$pairs): void
    {
        if ($value === null) {
            return;
        }
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                self::flatten($key . '[' . $k . ']', $v, $pairs);
            }

            return;
        }
        $pairs[] = rawurlencode($key) . '=' . rawurlencode(is_bool($value) ? ($value ? 'true' : 'false') : (string) $value);
    }

    /**
     * A webhook-aláírás ellenőrzése (Stripe-Signature: t=…,v1=…); érvényes esetben az esemény, különben null.
     * A STRIPE_WEBHOOK_SECRET több kulcsot is tartalmazhat vesszővel elválasztva (a saját fiók és a Connect külön végpont).
     *
     * @return array<string, mixed>|null
     */
    public function verifyWebhook(string $payload, ?string $signatureHeader, int $now): ?array
    {
        if ($this->webhookSecret === null || trim($this->webhookSecret) === '' || $signatureHeader === null || trim($signatureHeader) === '') {
            return null;
        }
        foreach (explode(',', $this->webhookSecret) as $secret) {
            if (trim($secret) !== '' && ($event = $this->verifyWith($payload, $signatureHeader, $now, trim($secret))) !== null) {
                return $event;
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    private function verifyWith(string $payload, string $header, int $now, string $secret): ?array
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $pair = explode('=', $part, 2);
            if (count($pair) !== 2) {
                continue;
            }
            match (trim($pair[0])) {
                't' => $timestamp = trim($pair[1]),
                'v1' => $signatures[] = trim($pair[1]),
                default => null,
            };
        }
        if ($timestamp === null || !ctype_digit($timestamp) || $signatures === [] || abs($now - (int) $timestamp) > self::WEBHOOK_TOLERANCE_SECONDS) {
            return null;
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                $event = json_decode($payload, true);

                return is_array($event) ? $event : null;
            }
        }

        return null;
    }
}
