<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\InvoicingSettingsRequest;
use App\Dto\Request\MarkPaidRequest;
use App\Dto\Request\StandaloneInvoiceRequest;
use App\Http\ApiException;
use App\Invoicing\DocumentService;
use App\Invoicing\InvoiceService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Számlázás: a számlázó összekötése, önálló számlák / nyugták, kintlévőségek és a foglalás kézi bizonylata. */
#[Route('/api/v1/businesses/{business}', requirements: ['business' => '\d+'])]
final class InvoicingController extends AbstractController
{
    private const METHODS = ['online', 'card', 'cash', 'transfer', 'other', 'voucher'];

    public function __construct(private readonly InvoiceService $service, private readonly DocumentService $documents)
    {
    }

    #[Route('/invoicing-settings', methods: ['GET'])]
    public function settings(int $business): JsonResponse
    {
        return new JsonResponse($this->service->settings($business));
    }

    #[Route('/invoicing-settings', methods: ['PUT'])]
    public function updateSettings(int $business, #[MapRequestPayload] InvoicingSettingsRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->updateSettings($business, $dto));
    }

    /** Számlázz.hu Agent-kulcs ellenőrzése (bizonylat kiállítása nélkül; a mentett vagy a most megadott kulccsal). */
    #[Route('/invoicing-settings/test-szamlazz', methods: ['POST'])]
    public function testSzamlazz(int $business, Request $request): Response
    {
        $key = $request->getContent() === '' ? null : ($request->toArray()['agent_key'] ?? null);
        $this->service->testSzamlazz($business, is_string($key) ? $key : null);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** Billingo kapcsolat-teszt + számlatömbök. */
    #[Route('/invoicing-settings/billingo-blocks', methods: ['POST'])]
    public function billingoBlocks(int $business, Request $request): JsonResponse
    {
        $key = $request->getContent() === '' ? null : ($request->toArray()['api_key'] ?? null);

        return new JsonResponse($this->service->billingoBlocks($business, is_string($key) ? $key : null));
    }

    #[Route('/invoices', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        $q = $request->query;
        $s = static fn (string $k): ?string => is_string($q->get($k)) ? mb_substr((string) $q->get($k), 0, 100) : null;

        return new JsonResponse($this->service->list($business, $s('customer'), $s('date_from'), $s('date_to'), $s('payment'), $q->getInt('page', 0), $q->getInt('size', 20)));
    }

    #[Route('/invoices', methods: ['POST'])]
    public function store(int $business, #[MapRequestPayload] StandaloneInvoiceRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->issue($business, $dto), Response::HTTP_CREATED);
    }

    #[Route('/invoices/{invoice}/paid', requirements: ['invoice' => '\d+'], methods: ['POST'])]
    public function markPaid(int $business, int $invoice, #[MapRequestPayload] MarkPaidRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->markPaid($business, $invoice, $dto));
    }

    #[Route('/invoices/{invoice}/unpaid', requirements: ['invoice' => '\d+'], methods: ['POST'])]
    public function markUnpaid(int $business, int $invoice): JsonResponse
    {
        return new JsonResponse($this->service->markUnpaid($business, $invoice));
    }

    #[Route('/invoices/{invoice}/remind', requirements: ['invoice' => '\d+'], methods: ['POST'])]
    public function remind(int $business, int $invoice): JsonResponse
    {
        return new JsonResponse($this->service->remind($business, $invoice));
    }

    #[Route('/invoices/receivable-settings', methods: ['PUT'])]
    public function receivableSettings(int $business, Request $request): JsonResponse
    {
        $body = $request->toArray();
        if (!is_int($body['payment_terms_days'] ?? null) || !is_bool($body['auto_payment_reminders'] ?? null)) {
            throw ApiException::field('payment_terms_days', 'A mező megadása kötelező.');
        }

        return new JsonResponse($this->service->updateReceivableSettings($business, $body['payment_terms_days'], $body['auto_payment_reminders']));
    }

    /** A bizonylat PDF-je: a Billingónál átirányítás a nyilvános linkre, a Számlázz.hu-nál maga a fájl. */
    #[Route('/invoices/{invoice}/pdf', requirements: ['invoice' => '\d+'], methods: ['GET'])]
    public function pdf(int $business, int $invoice): Response
    {
        return DocumentController::fileResponse($this->documents->pdf($business, 'standalone', $invoice));
    }

    #[Route('/appointments/{appointment}/invoice', requirements: ['appointment' => '\d+'], methods: ['POST'])]
    public function issueForAppointment(int $business, int $appointment, Request $request): JsonResponse
    {
        $body = $request->getContent() === '' ? [] : $request->toArray();
        $method = $body['payment_method'] ?? null;
        $kind = $body['kind'] ?? null;
        if ($method !== null && !in_array($method, self::METHODS, true)) {
            throw ApiException::field('payment_method', 'A mező értéke érvénytelen.');
        }
        if ($kind !== null && !in_array($kind, ['receipt', 'invoice'], true)) {
            throw ApiException::field('kind', 'A mező értéke érvénytelen.');
        }

        return new JsonResponse($this->service->issueForAppointment($business, $appointment, $method, $kind), Response::HTTP_CREATED);
    }

    #[Route('/appointments/{appointment}/invoice/{invoice}/pdf', requirements: ['appointment' => '\d+', 'invoice' => '\d+'], methods: ['GET'])]
    public function appointmentInvoicePdf(int $business, int $appointment, int $invoice): Response
    {
        return DocumentController::fileResponse($this->documents->appointmentInvoicePdf($business, $appointment, $invoice));
    }
}
