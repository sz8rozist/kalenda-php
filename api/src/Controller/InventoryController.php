<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Request\OrderSaveRequest;
use App\Dto\Request\ProductSaveRequest;
use App\Dto\Request\ProductSellRequest;
use App\Dto\Request\ServiceMaterialsRequest;
use App\Dto\Request\SupplierSaveRequest;
use App\Http\Fields;
use App\Inventory\ProductService;
use App\Inventory\PurchasingService;
use App\Inventory\ServiceRecipes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Készlet: termékek, termékeladás, szolgáltatás-receptek, beszállítók és beszerzési rendelések. */
#[Route('/api/v1/businesses/{business}', requirements: ['business' => '\d+'])]
final class InventoryController extends AbstractController
{
    public function __construct(
        private readonly ProductService $products,
        private readonly PurchasingService $purchasing,
        private readonly ServiceRecipes $recipes,
    ) {
    }

    // ─── Termékek ──────────────────────────────────────────────────────────────

    #[Route('/products', methods: ['GET'])]
    public function products(int $business, Request $request): JsonResponse
    {
        $search = $request->query->get('search');

        return new JsonResponse($this->products->list(
            $business,
            is_string($search) ? mb_substr($search, 0, 100) : null,
            $request->query->getBoolean('low_stock'),
            $request->query->getInt('page', 0),
            $request->query->getInt('size', 20),
        ));
    }

    #[Route('/products/{product}', requirements: ['product' => '\d+'], methods: ['GET'])]
    public function product(int $business, int $product): JsonResponse
    {
        return new JsonResponse($this->products->show($business, $product));
    }

    #[Route('/products', methods: ['POST'])]
    public function storeProduct(int $business, #[MapRequestPayload] ProductSaveRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->products->save($business, null, $dto, Fields::present($request)), Response::HTTP_CREATED);
    }

    #[Route('/products/{product}', requirements: ['product' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function updateProduct(int $business, int $product, #[MapRequestPayload] ProductSaveRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->products->save($business, $product, $dto, Fields::present($request)));
    }

    #[Route('/products/{product}', requirements: ['product' => '\d+'], methods: ['DELETE'])]
    public function destroyProduct(int $business, int $product): JsonResponse
    {
        return new JsonResponse($this->products->delete($business, $product));
    }

    #[Route('/product-sales', methods: ['POST'])]
    public function sell(int $business, #[MapRequestPayload] ProductSellRequest $dto): JsonResponse
    {
        return new JsonResponse($this->products->sell($business, $dto), Response::HTTP_CREATED);
    }

    // ─── Recept ────────────────────────────────────────────────────────────────

    #[Route('/services/{service}/materials', requirements: ['service' => '\d+'], methods: ['PUT'])]
    public function materials(int $business, int $service, #[MapRequestPayload] ServiceMaterialsRequest $dto): JsonResponse
    {
        return new JsonResponse($this->recipes->replace($business, $service, $dto));
    }

    // ─── Beszállítók ───────────────────────────────────────────────────────────

    #[Route('/suppliers', methods: ['GET'])]
    public function suppliers(int $business): JsonResponse
    {
        return new JsonResponse($this->purchasing->suppliers($business));
    }

    #[Route('/suppliers', methods: ['POST'])]
    public function storeSupplier(int $business, #[MapRequestPayload] SupplierSaveRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->purchasing->saveSupplier($business, null, $dto, Fields::present($request)), Response::HTTP_CREATED);
    }

    #[Route('/suppliers/{supplier}', requirements: ['supplier' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function updateSupplier(int $business, int $supplier, #[MapRequestPayload] SupplierSaveRequest $dto, Request $request): JsonResponse
    {
        return new JsonResponse($this->purchasing->saveSupplier($business, $supplier, $dto, Fields::present($request)));
    }

    #[Route('/suppliers/{supplier}', requirements: ['supplier' => '\d+'], methods: ['DELETE'])]
    public function destroySupplier(int $business, int $supplier): JsonResponse
    {
        return new JsonResponse($this->purchasing->deleteSupplier($business, $supplier));
    }

    #[Route('/suppliers/{supplier}/suggestions', requirements: ['supplier' => '\d+'], methods: ['GET'])]
    public function suggestions(int $business, int $supplier): JsonResponse
    {
        return new JsonResponse($this->purchasing->suggestions($business, $supplier));
    }

    // ─── Beszerzési rendelések ─────────────────────────────────────────────────

    #[Route('/purchase-orders', methods: ['GET'])]
    public function orders(int $business, Request $request): JsonResponse
    {
        $status = $request->query->get('status');

        return new JsonResponse($this->purchasing->listOrders($business, is_string($status) ? mb_substr($status, 0, 20) : null, $request->query->getInt('page', 0), $request->query->getInt('size', 20)));
    }

    #[Route('/purchase-orders/{order}', requirements: ['order' => '\d+'], methods: ['GET'])]
    public function order(int $business, int $order): JsonResponse
    {
        return new JsonResponse($this->purchasing->showOrder($business, $order));
    }

    #[Route('/purchase-orders', methods: ['POST'])]
    public function storeOrder(int $business, #[MapRequestPayload] OrderSaveRequest $dto): JsonResponse
    {
        return new JsonResponse($this->purchasing->saveOrder($business, null, $dto), Response::HTTP_CREATED);
    }

    #[Route('/purchase-orders/{order}', requirements: ['order' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function updateOrder(int $business, int $order, #[MapRequestPayload] OrderSaveRequest $dto): JsonResponse
    {
        return new JsonResponse($this->purchasing->saveOrder($business, $order, $dto));
    }

    #[Route('/purchase-orders/{order}/ordered', requirements: ['order' => '\d+'], methods: ['POST'])]
    public function markOrdered(int $business, int $order): JsonResponse
    {
        return new JsonResponse($this->purchasing->markOrdered($business, $order));
    }

    #[Route('/purchase-orders/{order}/receive', requirements: ['order' => '\d+'], methods: ['POST'])]
    public function receive(int $business, int $order, Request $request): JsonResponse
    {
        $body = $request->getContent() === '' ? [] : $request->toArray();
        $received = is_array($body['received'] ?? null) ? $body['received'] : [];

        return new JsonResponse($this->purchasing->receive($business, $order, $received));
    }

    #[Route('/purchase-orders/{order}/cancel', requirements: ['order' => '\d+'], methods: ['POST'])]
    public function cancel(int $business, int $order): JsonResponse
    {
        return new JsonResponse($this->purchasing->cancel($business, $order));
    }
}
