<?php

declare(strict_types=1);

namespace App\Media;

use App\Http\ApiException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * A nem nyilvános feltöltések (költség-bizonylatok) tára a fájlrendszeren – a Laravel „public” lemezével azonos mappaszerkezettel és
 * fájlnevekkel (pl. `receipts/<40 karakter>.pdf`), így a meglévő feltöltések az átállás után is megtalálhatók. A gyökér a
 * `STORAGE_PATH`; élesben tartós kötetre kell tenni. A fájlokat sosem szolgáljuk ki közvetlenül, csak jogosultság-ellenőrzés után.
 */
final class PrivateStorage
{
    private const ALPHABET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    private const MIME = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];

    public function __construct(#[Autowire('%app.storage_path%')] private readonly string $root)
    {
    }

    /**
     * Elmenti a feltöltött fájlt; a visszaadott érték a relatív útvonal. Engedélyezett: jpg, jpeg, png, pdf, legfeljebb 5 MB.
     */
    public function store(?UploadedFile $file, string $directory, string $field): string
    {
        if ($file === null) {
            throw ApiException::field($field, 'A mező megadása kötelező.');
        }
        if (!$file->isValid()) {
            throw ApiException::field($field, 'A fájl feltöltése nem sikerült.');
        }
        $extension = strtolower($file->getClientOriginalExtension());
        if (!isset(self::MIME[$extension])) {
            throw ApiException::field($field, 'A fájl típusa nem engedélyezett (jpg, jpeg, png vagy pdf).');
        }
        if ($file->getSize() > 5120 * 1024) {
            throw ApiException::field($field, 'A fájl mérete legfeljebb 5120 kilobájt lehet.');
        }
        // A kiterjesztés mellett a tartalmat is ellenőrizzük (pl. átnevezett futtatható fájl ne kerüljön be).
        $detected = $file->getMimeType();
        if ($detected !== self::MIME[$extension]) {
            throw ApiException::field($field, 'A fájl tartalma nem egyezik a kiterjesztésével.');
        }

        $relative = $directory . '/' . self::random(40) . '.' . $extension;
        $full = $this->resolve($relative);
        if (!is_dir(dirname($full)) && !mkdir(dirname($full), 0775, true) && !is_dir(dirname($full))) {
            throw new \RuntimeException('A mappa nem hozható létre.');
        }
        $file->move(dirname($full), basename($full));

        return $relative;
    }

    public function exists(string $relative): bool
    {
        return is_file($this->resolve($relative));
    }

    public function delete(?string $relative): void
    {
        if ($relative === null || $relative === '') {
            return;
        }
        $full = $this->resolve($relative);
        if (is_file($full)) {
            unlink($full);
        }
    }

    /** A fájl teljes útvonala; a gyökéren kívülre mutató (../) útvonalat elutasítja. */
    public function resolve(string $relative): string
    {
        if (str_contains($relative, '..') || str_contains($relative, "\0")) {
            throw new \InvalidArgumentException('Érvénytelen tárolási útvonal.');
        }

        return rtrim($this->root, '/') . '/' . ltrim($relative, '/');
    }

    public static function contentType(string $relative): string
    {
        return self::MIME[strtolower(pathinfo($relative, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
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
