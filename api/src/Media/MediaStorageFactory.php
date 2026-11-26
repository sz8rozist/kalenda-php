<?php

declare(strict_types=1);

namespace App\Media;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** A MEDIA_STORAGE szerinti képtár: `s3` (MinIO / S3) vagy `local` (fájlrendszer, alapértelmezett fejlesztéshez). */
final class MediaStorageFactory
{
    public function __construct(
        private readonly HttpClientInterface $http,
        #[Autowire('%app.media_storage%')] private readonly string $mode,
        #[Autowire('%app.storage_path%')] private readonly string $storagePath,
        #[Autowire('%app.media_s3_endpoint%')] private readonly string $endpoint,
        #[Autowire('%app.media_s3_bucket%')] private readonly string $bucket,
        #[Autowire('%app.media_s3_region%')] private readonly string $region,
        #[Autowire('%app.media_s3_access_key%')] private readonly ?string $accessKey,
        #[Autowire('%app.media_s3_secret_key%')] private readonly ?string $secretKey,
    ) {
    }

    public function create(): MediaStorage
    {
        if ($this->mode === 's3') {
            return new S3MediaStorage($this->http, $this->endpoint, $this->bucket, $this->region, (string) $this->accessKey, (string) $this->secretKey);
        }

        return new LocalMediaStorage(rtrim($this->storagePath, '/') . '/media');
    }
}
