<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A mobilalkalmazás indításkori beállításai (nyilvános): a minimum kliensverzió és a store-linkek – az app ezzel dönti el, hogy az
 * elavult verziót frissítésre kényszeríti-e. Üres minimum = nincs kényszer. A közösségi belépés (Google, Apple) az ügyfél-app
 * fázisában jön, addig mindkettő false.
 */
#[Route('/api/v1/app-config', methods: ['GET'])]
final class AppConfigController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.mobile_min_version%')] private readonly ?string $minVersion,
        #[Autowire('%app.mobile_android_store_url%')] private readonly ?string $androidStoreUrl,
        #[Autowire('%app.mobile_ios_store_url%')] private readonly ?string $iosStoreUrl,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        $blank = static fn (?string $v): ?string => $v === null || trim($v) === '' ? null : trim($v);

        return new JsonResponse([
            'min_version' => $blank($this->minVersion), 'android_store_url' => $blank($this->androidStoreUrl), 'ios_store_url' => $blank($this->iosStoreUrl),
            'google_login' => false, 'apple_login' => false,
        ]);
    }
}
