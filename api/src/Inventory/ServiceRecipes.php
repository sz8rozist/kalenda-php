<?php

declare(strict_types=1);

namespace App\Inventory;

use App\Business\BusinessAccess;
use App\Dto\Request\ServiceMaterialsRequest;
use App\Http\ApiException;
use App\Offering\ServiceMapper;
use App\Offering\ServiceRepository;
use App\Subscription\Plans;
use Psr\Clock\ClockInterface;

/** A szolgáltatás anyagszükséglete („receptje”) és a belőle számolt fedezet – Készlet modul (csomag: inventory). */
final class ServiceRecipes
{
    public function __construct(
        private readonly InventoryRepository $repo,
        private readonly ServiceRepository $services,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * A recept sorai és a fedezet a szolgáltatás válaszába (üres tömb, ha a csomag nem tartalmazza a készletet).
     *
     * @param array<string, mixed> $service
     *
     * @return array<string, mixed>
     */
    public function extra(int $businessId, array $service): array
    {
        if (!$this->plans->hasFeature($businessId, 'inventory')) {
            return [];
        }
        $rows = $this->repo->recipe((int) $service['id']);
        $extra = ['materials' => array_map(static fn (array $m) => [
            'product_id' => (int) $m['product_id'], 'quantity' => (float) $m['quantity'],
            'product' => $m['product_name'] === null ? null : [
                'id' => (int) $m['product_id'], 'name' => $m['product_name'], 'package_size' => $m['package_size'] === null ? null : (float) $m['package_size'],
                'package_unit' => $m['package_unit'], 'cost_price_huf' => $m['cost_price_huf'] === null ? null : (int) $m['cost_price_huf'],
            ],
        ], $rows)];
        if ($rows !== []) {
            $cost = array_sum(array_map(static fn (array $m) => self::cost($m), $rows));
            $price = (int) ($service['price_huf'] ?? 0);
            $extra['margin'] = [
                'material_cost_huf' => $cost, 'margin_huf' => $price - $cost,
                'margin_percent' => $price > 0 ? round(($price - $cost) / $price * 1000) / 10 : null,
            ];
        }

        return $extra;
    }

    /** A recept-sor termék-darabban (kiszerelés nélkül a mennyiség maga). @param array<string, mixed> $m */
    public static function units(array $m): float
    {
        $size = $m['package_size'] !== null && (float) $m['package_size'] != 0.0 ? (float) $m['package_size'] : 1.0;

        return (float) $m['quantity'] / $size;
    }

    /** A recept szerinti mennyiség a termék beszerzési árán. @param array<string, mixed> $m */
    public static function cost(array $m): int
    {
        return (int) max(0, round(self::units($m) * (int) ($m['cost_price_huf'] ?? 0)));
    }

    /** A recept teljes cseréje. @return array<string, mixed> */
    public function replace(int $businessId, int $serviceId, ServiceMaterialsRequest $request): array
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'inventory');
        $service = $this->services->find($businessId, $serviceId) ?? throw ApiException::notFound('Nem található.');

        $seen = [];
        $lines = [];
        foreach ($request->materials ?? [] as $i => $row) {
            $productId = is_array($row) ? ($row['product_id'] ?? null) : null;
            $quantity = is_array($row) ? ($row['quantity'] ?? null) : null;
            if (!is_int($productId)) {
                throw ApiException::field("materials.{$i}.product_id", 'A mező megadása kötelező.');
            }
            if (!is_numeric($quantity) || (float) $quantity <= 0 || (float) $quantity > 1000000) {
                throw ApiException::field("materials.{$i}.quantity", 'Az értéknek nagyobbnak kell lennie, mint 0.');
            }
            if (isset($seen[$productId])) {
                throw ApiException::field("materials.{$i}.product_id", 'Ez az érték már szerepel a listában.');
            }
            $seen[$productId] = true;
            if ($productId <= 0 || !$this->repo->productExists($businessId, $productId)) {
                throw ApiException::field("materials.{$i}.product_id", 'A kiválasztott termék érvénytelen.');
            }
            $lines[] = ['product_id' => $productId, 'quantity' => $quantity];
        }
        $this->repo->replaceRecipe($serviceId, $lines, $this->clock->now()->format('Y-m-d H:i:s'));

        return ServiceMapper::toArray($service) + $this->extra($businessId, $service);
    }
}
