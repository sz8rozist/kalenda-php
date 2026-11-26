<?php

declare(strict_types=1);

namespace App\Controller;

use App\Business\BusinessService;
use App\Dto\Request\BusinessModeRequest;
use App\Dto\Request\BusinessPolicyRequest;
use App\Dto\Request\CreateBusinessRequest;
use App\Dto\Request\UpdateBusinessRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** A vállalkozás indítása, adatlapja, üzemmódja és lemondási szabályai (a végpontokhoz a security.yaml bejelentkezést kér). */
#[Route('/api/v1/businesses')]
final class BusinessController extends AbstractController
{
    public function __construct(private readonly BusinessService $service)
    {
    }

    #[Route('', methods: ['POST'])]
    public function store(#[MapRequestPayload] CreateBusinessRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->create($dto), 201);
    }

    #[Route('/{business}', requirements: ['business' => '\d+'], methods: ['GET'])]
    public function show(int $business): JsonResponse
    {
        return new JsonResponse($this->service->show($business));
    }

    #[Route('/{business}', requirements: ['business' => '\d+'], methods: ['PATCH'])]
    public function update(int $business, #[MapRequestPayload] UpdateBusinessRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->update($business, $dto, self::givenFields($request)));
    }

    #[Route('/{business}/mode', requirements: ['business' => '\d+'], methods: ['PUT'])]
    public function updateMode(int $business, #[MapRequestPayload] BusinessModeRequest $dto): JsonResponse
    {
        return new JsonResponse($this->service->updateMode($business, $dto));
    }

    #[Route('/{business}/policy', requirements: ['business' => '\d+'], methods: ['PUT'])]
    public function updatePolicy(int $business, #[MapRequestPayload] BusinessPolicyRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->service->updatePolicy($business, $dto, in_array('no_show_threshold', self::givenFields($request), true)));
    }

    /**
     * A kérés törzsében megadott (akár null értékű) mezők – a részleges módosításnál az elmaradt mező változatlan, a null töröl.
     *
     * @return list<string>
     */
    private static function givenFields(Request $request): array
    {
        try {
            return array_map('strval', array_keys($request->toArray()));
        } catch (\Throwable) {
            return [];
        }
    }
}
