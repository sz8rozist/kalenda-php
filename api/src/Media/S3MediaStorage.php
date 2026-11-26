<?php

declare(strict_types=1);

namespace App\Media;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * S3-kompatibilis tár (MinIO vagy bármely S3), SDK nélkül: AWS Signature V4 aláírású nyers HTTP-kérések, path-style címzéssel és
 * endpoint-felülírással, így a MinIO és az AWS S3 / Cloudflare R2 ugyanúgy megy. A hiányzó vödröt az első mentésnél létrehozza.
 */
final class S3MediaStorage implements MediaStorage
{
    private const CACHE_CONTROL = 'public, max-age=31536000, immutable';

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $endpoint,
        private readonly string $bucket,
        private readonly string $region,
        private readonly string $accessKey,
        private readonly string $secretKey,
    ) {
    }

    public function put(string $key, string $data, string $contentType): void
    {
        $response = $this->send('PUT', $key, $data, ['Content-Type' => $contentType, 'Cache-Control' => self::CACHE_CONTROL]);
        if ($response->getStatusCode() === 404 && str_contains($response->getContent(false), 'NoSuchBucket')) {
            $this->send('PUT', '', '')->getStatusCode();
            $response = $this->send('PUT', $key, $data, ['Content-Type' => $contentType, 'Cache-Control' => self::CACHE_CONTROL]);
        }
        $this->ensureOk($response, 'mentés');
    }

    public function delete(string $key): void
    {
        $status = $this->send('DELETE', $key)->getStatusCode();
        if ($status >= 300 && $status !== 404) {
            throw new \RuntimeException('A kép törlése sikertelen (' . $status . ').');
        }
    }

    public function exists(string $key): bool
    {
        return $this->send('HEAD', $key)->getStatusCode() === 200;
    }

    public function read(string $key): ?array
    {
        $response = $this->send('GET', $key);
        if ($response->getStatusCode() === 404) {
            return null;
        }
        $this->ensureOk($response, 'olvasás');

        return ['data' => $response->getContent(), 'contentType' => $response->getHeaders(false)['content-type'][0] ?? 'application/octet-stream'];
    }

    /** @param array<string, string> $headers */
    private function send(string $method, string $key, string $body = '', array $headers = []): ResponseInterface
    {
        $base = parse_url($this->endpoint);
        $host = ($base['host'] ?? '') . (isset($base['port']) ? ':' . $base['port'] : '');
        $path = '/' . $this->bucket . ($key === '' ? '' : '/' . implode('/', array_map('rawurlencode', explode('/', $key))));
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $amzDate = $now->format('Ymd\THis\Z');
        $date = $now->format('Ymd');
        $payloadHash = hash('sha256', $body);

        $signed = ['host' => $host, 'x-amz-content-sha256' => $payloadHash, 'x-amz-date' => $amzDate];
        ksort($signed);
        $canonicalHeaders = '';
        foreach ($signed as $name => $value) {
            $canonicalHeaders .= $name . ':' . $value . "\n";
        }
        $signedNames = implode(';', array_keys($signed));
        $canonical = implode("\n", [$method, $path, '', $canonicalHeaders, $signedNames, $payloadHash]);
        $scope = $date . '/' . $this->region . '/s3/aws4_request';
        $stringToSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonical)]);
        $kSigning = hash_hmac('sha256', 'aws4_request', hash_hmac('sha256', 's3', hash_hmac('sha256', $this->region, hash_hmac('sha256', $date, 'AWS4' . $this->secretKey, true), true), true), true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        return $this->http->request($method, rtrim($this->endpoint, '/') . $path, [
            'headers' => $headers + [
                'x-amz-content-sha256' => $payloadHash, 'x-amz-date' => $amzDate,
                'Authorization' => sprintf('AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s', $this->accessKey, $scope, $signedNames, $signature),
            ],
            'body' => $body,
            'timeout' => 15,
        ]);
    }

    private function ensureOk(ResponseInterface $response, string $what): void
    {
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException(sprintf('A képtár %s sikertelen (%d): %s', $what, $status, substr($response->getContent(false), 0, 200)));
        }
    }
}
