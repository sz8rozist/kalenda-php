<?php

declare(strict_types=1);

namespace App\Push;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Firebase Cloud Messaging (HTTP v1) kliens, külső SDK nélkül: a service account kulcsával aláírt JWT-t OAuth2 hozzáférési tokenre
 * cseréli (a tokent a lejáratáig a gyorsítótárban tartja), majd üzenetenként egy POST-ot küld. Az iOS-eszközök is FCM-en át érhetők
 * (az APNs-kulcsot a Firebase-projektben kell feltölteni). Beállítás nélkül (`FCM_CREDENTIALS`) kikapcsolt.
 */
final class FcmClient
{
    public const SENT = 'sent';
    public const UNREGISTERED = 'unregistered';
    public const FAILED = 'failed';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const TIMEOUT = 15;

    /** @var array{project_id: string, client_email: string, token_uri: string, key: \OpenSSLAsymmetricKey}|null */
    private ?array $account = null;

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.fcm_credentials%')] private readonly ?string $credentials,
        #[Autowire('%app.fcm_api_base%')] private readonly string $base,
    ) {
    }

    public function enabled(): bool
    {
        return $this->credentials !== null && trim($this->credentials) !== '' && $this->credentials !== 'null';
    }

    /**
     * Egy eszközre küld. Az üzenet-szintű hibát (érvénytelen token, FCM-hiba) eredményként adja; kivételt csak az azonosítás hibája dob.
     *
     * @param array<string, string> $data az app navigációjához (az értékek szövegek)
     */
    public function send(string $deviceToken, string $title, string $body, array $data = []): string
    {
        $bearer = $this->accessToken();
        $message = [
            'token' => $deviceToken,
            'notification' => ['title' => $title, 'body' => $body],
            'data' => (object) array_map('strval', $data),
            'android' => ['priority' => 'HIGH'],
            'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
        ];
        $response = $this->http->request('POST', rtrim($this->base, '/') . '/v1/projects/' . $this->account()['project_id'] . '/messages:send', [
            'headers' => ['Authorization' => 'Bearer ' . $bearer], 'json' => ['message' => $message], 'timeout' => self::TIMEOUT,
        ]);
        $status = $response->getStatusCode();
        if ($status >= 200 && $status < 300) {
            return self::SENT;
        }
        $text = $response->getContent(false);
        if ($status === 404 || str_contains($text, 'UNREGISTERED')) {
            return self::UNREGISTERED;
        }
        $this->logger->warning('FCM küldés sikertelen ({status}): {text}', ['status' => $status, 'text' => $text]);

        return self::FAILED;
    }

    private function accessToken(): string
    {
        $account = $this->account();

        return $this->cache->get('fcm_access_token_' . md5($account['client_email']), function (ItemInterface $item) use ($account): string {
            $now = time();
            $unsigned = self::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)) . '.' . self::b64(json_encode([
                'iss' => $account['client_email'], 'scope' => self::SCOPE, 'aud' => $account['token_uri'], 'iat' => $now, 'exp' => $now + 3600,
            ], JSON_THROW_ON_ERROR));
            if (!openssl_sign($unsigned, $signature, $account['key'], OPENSSL_ALGO_SHA256)) {
                throw new \RuntimeException('A JWT aláírása sikertelen.');
            }
            $response = $this->http->request('POST', $account['token_uri'], [
                'body' => ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned . '.' . self::b64($signature)],
                'timeout' => self::TIMEOUT,
            ]);
            if ($response->getStatusCode() !== 200) {
                throw new \RuntimeException('Az FCM-azonosítás sikertelen (' . $response->getStatusCode() . ').');
            }
            $json = $response->toArray();
            $item->expiresAfter(max(60, (int) ($json['expires_in'] ?? 3600) - 60));

            return (string) $json['access_token'];
        });
    }

    /** @return array{project_id: string, client_email: string, token_uri: string, key: \OpenSSLAsymmetricKey} */
    private function account(): array
    {
        if ($this->account === null) {
            $configured = trim((string) $this->credentials);
            // Fájl útvonala vagy maga a JSON; a kulcs tartalmát sosem naplózzuk.
            $json = str_starts_with($configured, '{') ? $configured : (is_file($configured) ? (string) file_get_contents($configured) : '');
            $data = json_decode($json, true);
            $key = is_array($data) ? openssl_pkey_get_private((string) ($data['private_key'] ?? '')) : false;
            if (!is_array($data) || $key === false) {
                throw new \RuntimeException('Az FCM service account nem olvasható (FCM_CREDENTIALS).');
            }
            $this->account = [
                'project_id' => (string) ($data['project_id'] ?? ''), 'client_email' => (string) ($data['client_email'] ?? ''),
                'token_uri' => (string) ($data['token_uri'] ?? 'https://oauth2.googleapis.com/token'), 'key' => $key,
            ];
        }

        return $this->account;
    }

    private static function b64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
