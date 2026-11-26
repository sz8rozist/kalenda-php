<?php

declare(strict_types=1);

namespace App\Controller;

use App\Admin\AdminService;
use App\Dto\Request\AdminFeedbackUpdateRequest;
use App\Http\ApiException;
use App\Http\Fields;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Platform-admin (csak HTTP-leképezés; a jogosultságot az AdminService ellenőrzi). */
#[Route('/api/v1/admin')]
final class AdminController extends AbstractController
{
    private const FEEDBACK_STATUSES = ['new', 'in_progress', 'resolved', 'rejected'];

    public function __construct(private readonly AdminService $service)
    {
    }

    #[Route('/dashboard', methods: ['GET'])]
    public function dashboard(): JsonResponse
    {
        return new JsonResponse($this->service->dashboard());
    }

    #[Route('/businesses', methods: ['GET'])]
    public function businesses(Request $request): JsonResponse
    {
        $search = $request->query->get('search');
        if ($search !== null && mb_strlen((string) $search) > 100) {
            throw ApiException::field('search', 'A mező mérete legfeljebb 100 karakter lehet.');
        }
        $plan = $request->query->get('plan');
        if ($plan !== null && $plan !== '' && !in_array($plan, ['free', 'trial', 'basic', 'professional'], true)) {
            throw ApiException::field('plan', 'A mező értéke érvénytelen.');
        }

        return new JsonResponse($this->service->businesses($search, $plan, $request->query->getInt('page', 0), $request->query->getInt('size', 20)));
    }

    #[Route('/businesses/{business}/toggle', requirements: ['business' => '\d+'], methods: ['POST'])]
    public function toggle(int $business): JsonResponse
    {
        return new JsonResponse($this->service->toggle($business));
    }

    #[Route('/appointments', methods: ['GET'])]
    public function appointments(Request $request): JsonResponse
    {
        $date = null;
        $value = $request->query->get('date');
        if ($value !== null && $value !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);
            if ($date === false || $date->format('Y-m-d') !== $value) {
                throw ApiException::field('date', 'Az érték formátuma érvénytelen.');
            }
        }

        return new JsonResponse($this->service->appointments($request->query->get('status'), $date, $request->query->getInt('page', 0), $request->query->getInt('size', 30)));
    }

    #[Route('/feedback', methods: ['GET'])]
    public function feedback(Request $request): JsonResponse
    {
        $status = $request->query->get('status');
        if ($status !== null && $status !== '' && !in_array($status, self::FEEDBACK_STATUSES, true)) {
            throw ApiException::field('status', 'A mező értéke érvénytelen.');
        }
        $type = $request->query->get('type');
        if ($type !== null && $type !== '' && !in_array($type, ['bug', 'feature'], true)) {
            throw ApiException::field('type', 'A mező értéke érvénytelen.');
        }

        return new JsonResponse($this->service->feedback($status, $type, $request->query->getInt('page', 0), $request->query->getInt('size', 20)));
    }

    #[Route('/feedback/{feedback}', requirements: ['feedback' => '\d+'], methods: ['PATCH'])]
    public function updateFeedback(int $feedback, #[MapRequestPayload] AdminFeedbackUpdateRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->updateFeedback($feedback, $dto, Fields::present($request)));
    }
}
