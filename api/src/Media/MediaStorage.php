<?php

declare(strict_types=1);

namespace App\Media;

/**
 * A feltöltött, nyilvános képek tára (logó, borító, munkatárs- és szolgáltatás-fotó). Az azonosító az objektum-kulcs (pl.
 * `branding/<véletlen>.jpg`); az adatbázisban csak ez tárolódik, a nyilvános URL-t a {@see MediaService::url()} állítja össze.
 * Megvalósítások: S3 / MinIO (`MEDIA_STORAGE=s3`) és fájlrendszer (`local`, fejlesztéshez).
 */
interface MediaStorage
{
    public function put(string $key, string $data, string $contentType): void;

    public function delete(string $key): void;

    public function exists(string $key): bool;

    /** @return array{data: string, contentType: string}|null */
    public function read(string $key): ?array;
}
