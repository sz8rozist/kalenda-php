<?php

declare(strict_types=1);

namespace App\Controller;

use App\Invoicing\DocumentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Bizonylatok: az automatikus bizonylatok listája, sztornó, PDF és NAV-állapot (a bizonylatot a típusa + azonosítója adja meg). */
#[Route('/api/v1/businesses/{business}', requirements: ['business' => '\d+'])]
final class DocumentController extends AbstractController
{
    private const TYPE = 'appointment|standalone';

    public function __construct(private readonly DocumentService $service)
    {
    }

    #[Route('/invoices/auto-documents', methods: ['GET'])]
    public function auto(int $business): JsonResponse
    {
        return new JsonResponse($this->service->auto($business));
    }

    #[Route('/documents/{type}/{id}/cancel', requirements: ['type' => self::TYPE, 'id' => '\d+'], methods: ['POST'])]
    public function cancel(int $business, string $type, int $id, Request $request): JsonResponse
    {
        $body = $request->getContent() === '' ? [] : $request->toArray();
        $reason = isset($body['reason']) && is_string($body['reason']) ? mb_substr($body['reason'], 0, 200) : null;

        return new JsonResponse($this->service->cancel($business, $type, $id, $reason));
    }

    /** A bizonylat PDF-je: a Billingónál átirányítás a nyilvános linkre, a Számlázz.hu-nál maga a fájl. */
    #[Route('/documents/{type}/{id}/pdf', requirements: ['type' => self::TYPE, 'id' => '\d+'], methods: ['GET'])]
    public function pdf(int $business, string $type, int $id): Response
    {
        return self::fileResponse($this->service->pdf($business, $type, $id));
    }

    #[Route('/documents/{type}/{id}/nav-status', requirements: ['type' => self::TYPE, 'id' => '\d+'], methods: ['GET'])]
    public function navStatus(int $business, string $type, int $id): JsonResponse
    {
        return new JsonResponse($this->service->navStatus($business, $type, $id));
    }

    /** @param array{url: ?string, content: ?string, file_name: string} $file */
    public static function fileResponse(array $file): Response
    {
        if ($file['url'] !== null) {
            return new RedirectResponse($file['url']);
        }

        return new Response((string) $file['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $file['file_name'] . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
