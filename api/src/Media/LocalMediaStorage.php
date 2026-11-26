<?php

declare(strict_types=1);

namespace App\Media;

/** Fájlrendszeri képtár (fejlesztéshez): a `STORAGE_PATH` alatti `media/` mappa. */
final class LocalMediaStorage implements MediaStorage
{
    public function __construct(private readonly string $root)
    {
    }

    public function put(string $key, string $data, string $contentType): void
    {
        $path = $this->path($key);
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0775, true) && !is_dir(dirname($path))) {
            throw new \RuntimeException('A képmappa nem hozható létre.');
        }
        if (file_put_contents($path, $data) === false) {
            throw new \RuntimeException('A kép nem menthető.');
        }
    }

    public function delete(string $key): void
    {
        $path = $this->path($key);
        if (is_file($path)) {
            unlink($path);
        }
    }

    public function exists(string $key): bool
    {
        return is_file($this->path($key));
    }

    public function read(string $key): ?array
    {
        $path = $this->path($key);
        if (!is_file($path)) {
            return null;
        }

        return ['data' => (string) file_get_contents($path), 'contentType' => str_ends_with($key, '.png') ? 'image/png' : 'image/jpeg'];
    }

    private function path(string $key): string
    {
        // Útvonal-bejárás ellen: a kulcs csak a MediaService által generált alakú lehet.
        if (str_contains($key, '..') || str_contains($key, '\\')) {
            throw new \InvalidArgumentException('Érvénytelen képkulcs.');
        }

        return rtrim($this->root, '/') . '/' . $key;
    }
}
