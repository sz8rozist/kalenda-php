<?php

declare(strict_types=1);

namespace App\Media;

use App\Http\ApiException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Nyilvános képek tárolása: feldolgozás ({@see ImageProcessor}), mentés a {@see MediaStorage}-ba véletlen kulccsal, törlés. Az
 * adatbázisban az objektum-kulcs van; a nyilvános URL a saját domainen `/uploads/<kulcs>`.
 */
final class MediaService
{
    /** Az engedélyezett mappák – a privát fájlok (bizonylatok) sosem kerülnek ide, és a kiszolgálás is csak ezekből történik. */
    public const DIRECTORIES = ['branding', 'staff', 'services'];
    private const ALPHABET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    private const MAX_KILOBYTES = 5120;

    public function __construct(
        private readonly MediaStorage $storage,
        private readonly ImageProcessor $processor,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** A feldolgozott kép mentése; a visszaadott érték az objektum-kulcs. */
    public function storeImage(?UploadedFile $file, string $directory, int $maxWidth, int $maxHeight, string $field = 'file'): string
    {
        if (!in_array($directory, self::DIRECTORIES, true)) {
            throw new \InvalidArgumentException('Nem engedélyezett képmappa: ' . $directory);
        }
        if ($file === null) {
            throw ApiException::field($field, 'A mező megadása kötelező.');
        }
        if (!$file->isValid()) {
            throw ApiException::field($field, 'A fájl feltöltése nem sikerült.');
        }
        if (!in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw ApiException::field($field, 'A fájl típusa nem engedélyezett (jpg, jpeg, png vagy webp).');
        }
        if ($file->getSize() > self::MAX_KILOBYTES * 1024) {
            throw ApiException::field($field, 'A fájl mérete legfeljebb 5120 kilobájt lehet.');
        }

        $image = $this->processor->process((string) file_get_contents($file->getPathname()), $maxWidth, $maxHeight, $field);
        $key = $directory . '/' . self::random(40) . '.' . $image['extension'];
        $this->storage->put($key, $image['bytes'], $image['contentType']);

        return $key;
    }

    /** Törlés – a hiba nem állíthatja meg a hívó műveletet (a megmaradt fájl csak szemét). */
    public function delete(?string $key): void
    {
        if ($key === null || $key === '') {
            return;
        }
        try {
            $this->storage->delete($key);
        } catch (\Throwable $e) {
            $this->logger->warning('A kép törlése nem sikerült ({key}): {message}', ['key' => $key, 'message' => $e->getMessage()]);
        }
    }

    /** A nyilvános URL (relatív, ugyanazon a domainen); null, ha nincs kép. */
    public static function url(?string $key): ?string
    {
        return $key === null || $key === '' ? null : '/uploads/' . $key;
    }

    /** Engedélyezett-e a kulcs (mappa-lista) – a kiszolgálás használja. */
    public static function isAllowedKey(string $key): bool
    {
        $slash = strpos($key, '/');

        return $slash !== false && $slash > 0 && in_array(substr($key, 0, $slash), self::DIRECTORIES, true) && !str_contains($key, '..');
    }

    private static function random(int $length): string
    {
        $out = '';
        for ($i = 0; $i < $length; ++$i) {
            $out .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $out;
    }
}
