<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A Laravel Crypt (Illuminate\Encryption\Encrypter) formátuma, APP_KEY-vel: base64(json{iv, value, mac, tag}), AES-256-CBC, a
 * „value” a PHP-serialize-olt szöveg base64-elt titkosítottja, a „mac” a HMAC-SHA256(iv + value) hexben. Így a meglévő
 * (pl. számlázó-kulcs) oszlopok az átállás után is olvashatók, és a régi rendszer is olvasná az újakat.
 */
final class LaravelCrypt
{
    private ?string $key;

    public function __construct(#[Autowire('%app.key%')] ?string $appKey)
    {
        $this->key = self::parseKey($appKey);
    }

    /** APP_KEY: „base64:…” vagy nyers 32 karakteres kulcs (mint a Laravelben). */
    private static function parseKey(?string $appKey): ?string
    {
        if ($appKey === null || trim($appKey) === '') {
            return null;
        }
        $key = str_starts_with($appKey, 'base64:') ? base64_decode(substr($appKey, 7), true) : $appKey;
        if ($key === false || strlen($key) !== 32) {
            throw new \RuntimeException('Az APP_KEY nem érvényes AES-256 kulcs (32 bájt kell).');
        }

        return $key;
    }

    public function isConfigured(): bool
    {
        return $this->key !== null;
    }

    public function encrypt(string $value): string
    {
        $key = $this->requireKey();
        $iv = random_bytes(16);
        $encrypted = openssl_encrypt(serialize($value), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($encrypted === false) {
            throw new \RuntimeException('A titkosítás nem sikerült.');
        }
        $ivB64 = base64_encode($iv);
        $valueB64 = base64_encode($encrypted);

        return base64_encode(json_encode(['iv' => $ivB64, 'value' => $valueB64, 'mac' => hash_hmac('sha256', $ivB64 . $valueB64, $key), 'tag' => ''], JSON_UNESCAPED_SLASHES));
    }

    public function decrypt(string $payload): string
    {
        $key = $this->requireKey();
        $json = json_decode((string) base64_decode($payload, true), true);
        if (!is_array($json) || !isset($json['iv'], $json['value'], $json['mac'])) {
            throw new \RuntimeException('The payload is invalid.');
        }
        if (!hash_equals(hash_hmac('sha256', $json['iv'] . $json['value'], $key), (string) $json['mac'])) {
            throw new \RuntimeException('The MAC is invalid.');
        }
        $plain = openssl_decrypt((string) base64_decode($json['value'], true), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, (string) base64_decode($json['iv'], true));
        $value = $plain === false ? false : @unserialize($plain, ['allowed_classes' => false]);
        if (!is_string($value)) {
            throw new \RuntimeException('The payload is invalid.');
        }

        return $value;
    }

    private function requireKey(): string
    {
        return $this->key ?? throw new \RuntimeException('Az APP_KEY nincs beállítva – a titkosított oszlopok nem olvashatók.');
    }
}
