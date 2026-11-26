<?php

declare(strict_types=1);

namespace App\Controller;

use App\Media\MediaService;
use App\Media\MediaStorage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A feltöltött nyilvános képek kiszolgálása: `GET /uploads/<mappa>/<kulcs>`. Élesben a proxy (Caddy) a `/uploads/*` kéréseket
 * közvetlenül a vödörnek is továbbíthatja; ez a vezérlő a fejlesztéshez és a proxy nélküli telepítéshez kell.
 */
final class UploadsController extends AbstractController
{
    public function __construct(private readonly MediaStorage $storage)
    {
    }

    #[Route('/uploads/{key}', requirements: ['key' => '(branding|staff|services)/[A-Za-z0-9]+\.(jpg|png)'], methods: ['GET'])]
    public function __invoke(string $key): Response
    {
        if (!MediaService::isAllowedKey($key)) {
            return new Response('', 404);
        }
        $file = $this->storage->read($key);
        if ($file === null) {
            return new Response('', 404);
        }

        return new Response($file['data'], 200, ['Content-Type' => $file['contentType'], 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }
}
