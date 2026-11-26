<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiException;
use App\Payments\PayoutService;
use App\Reports\ReportService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Pénzügyi riportok. */
#[Route('/api/v1/businesses/{business}/reports', requirements: ['business' => '\d+'])]
final class ReportController extends AbstractController
{
    public function __construct(private readonly ReportService $service, private readonly PayoutService $payouts)
    {
    }

    /** A bankszámlára érkezett Stripe-utalások, tételesen a foglalásokhoz / bérletekhez párosítva. A `payout` a részletezett kifizetés. */
    #[Route('/payouts', methods: ['GET'])]
    public function payouts(int $business, Request $request): JsonResponse
    {
        $payout = $request->query->get('payout');
        if ($payout !== null && mb_strlen((string) $payout) > 100) {
            throw ApiException::field('payout', 'A mező mérete legfeljebb 100 karakter lehet.');
        }

        return new JsonResponse($this->payouts->overview($business, $payout === null || $payout === '' ? null : (string) $payout));
    }

    /** ?month=ÉÉÉÉ-HH; alapértelmezés az előző (lezárt) hónap. */
    #[Route('/accounting', methods: ['GET'])]
    public function accounting(int $business, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->accounting($business, $this->month($request)));
    }

    /** A könyvelőnek átadható ZIP (összesítő + bizonylatlista + kiadások). */
    #[Route('/accounting/download', methods: ['GET'])]
    public function accountingDownload(int $business, Request $request): Response
    {
        $file = $this->service->accountingDownload($business, $this->month($request));

        return new Response($file['content'], 200, ['Content-Type' => 'application/zip', 'Content-Disposition' => 'attachment; filename="' . $file['file_name'] . '"']);
    }

    #[Route('/cashflow', methods: ['GET'])]
    public function cashflow(int $business): JsonResponse
    {
        return new JsonResponse($this->service->cashflow($business));
    }

    private function month(Request $request): ?string
    {
        $month = $request->query->get('month');

        return is_string($month) ? $month : null;
    }
}
