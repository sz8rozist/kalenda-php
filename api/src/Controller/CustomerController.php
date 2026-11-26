<?php

declare(strict_types=1);

namespace App\Controller;

use App\Customers\CustomerService;
use App\Dto\Request\CustomerProfileRequest;
use App\Http\Fields;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Ügyféltörzs (mini-CRM, csomag: crm). */
#[Route('/api/v1/businesses/{business}/customers', requirements: ['business' => '\d+'])]
final class CustomerController extends AbstractController
{
    public function __construct(private readonly CustomerService $service)
    {
    }

    /** Keresés név / e-mail / telefon szerint; lapozás: page, size (legfeljebb 100). */
    #[Route('', methods: ['GET'])]
    public function index(int $business, Request $request): JsonResponse
    {
        $search = $request->query->get('search');

        return new JsonResponse($this->service->list(
            $business,
            is_string($search) ? mb_substr($search, 0, 100) : null,
            $request->query->getInt('page', 0),
            $request->query->getInt('size', 20),
        ));
    }

    #[Route('/{customer}', requirements: ['customer' => '\d+'], methods: ['GET'])]
    public function show(int $business, int $customer): JsonResponse
    {
        return new JsonResponse($this->service->show($business, $customer));
    }

    #[Route('/{customer}/appointments', requirements: ['customer' => '\d+'], methods: ['GET'])]
    public function appointments(int $business, int $customer, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->appointments($business, $customer, $request->query->getInt('page', 0)));
    }

    #[Route('/{customer}/profile', requirements: ['customer' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function updateProfile(int $business, int $customer, #[MapRequestPayload] CustomerProfileRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->updateProfile($business, $customer, $dto, Fields::present($request)));
    }
}
