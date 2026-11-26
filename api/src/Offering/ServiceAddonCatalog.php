<?php

declare(strict_types=1);

namespace App\Offering;

use App\Business\BusinessAccess;
use App\Dto\Request\ServiceAddonRequest;
use App\Http\ApiException;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Foglaláskor választható kiegészítők (csomag: addons). A már lefoglalt kiegészítők pillanatképként élnek
 * (appointment_addons), ezért egy kiegészítő törlése / átárazása a régi foglalásokat nem érinti.
 */
final class ServiceAddonCatalog
{
    public function __construct(
        private readonly Connection $db,
        private readonly ServiceRepository $services,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function list(int $businessId): array
    {
        $this->authorize($businessId);
        $links = [];
        foreach ($this->db->fetchAllAssociative(
            'SELECT l.service_addon_id, l.service_id FROM service_addon_service l JOIN service_addons a ON a.id = l.service_addon_id WHERE a.business_id = ? ORDER BY l.service_id',
            [$businessId],
        ) as $row) {
            $links[(int) $row['service_addon_id']][] = (int) $row['service_id'];
        }

        return array_map(
            static fn (array $a) => self::toArray($a, $links[(int) $a['id']] ?? []),
            $this->db->fetchAllAssociative('SELECT * FROM service_addons WHERE business_id = ? ORDER BY name ASC', [$businessId]),
        );
    }

    /** @return array<string, mixed> */
    public function create(int $businessId, ServiceAddonRequest $request): array
    {
        $this->authorize($businessId);
        $serviceIds = $this->serviceIds($businessId, $request);
        $stamp = $this->stamp();

        return $this->db->transactional(function () use ($businessId, $request, $serviceIds, $stamp): array {
            $this->db->insert('service_addons', $this->values($request) + ['business_id' => $businessId, 'created_at' => $stamp, 'updated_at' => $stamp]);
            $id = (int) $this->db->lastInsertId();
            $this->syncServices($id, $serviceIds);

            return $this->show($businessId, $id);
        });
    }

    /** @return array<string, mixed> */
    public function update(int $businessId, int $id, ServiceAddonRequest $request): array
    {
        $this->authorize($businessId);
        $this->find($businessId, $id);
        $serviceIds = $this->serviceIds($businessId, $request);

        return $this->db->transactional(function () use ($businessId, $id, $request, $serviceIds): array {
            $this->db->update('service_addons', $this->values($request) + ['updated_at' => $this->stamp()], ['id' => $id]);
            // sync(): a kapcsolatok pontosan a megadott szolgáltatások lesznek.
            $this->syncServices($id, $serviceIds);

            return $this->show($businessId, $id);
        });
    }

    public function delete(int $businessId, int $id): void
    {
        $this->authorize($businessId);
        $this->find($businessId, $id);
        $this->db->transactional(function () use ($id): void {
            $this->db->delete('service_addon_service', ['service_addon_id' => $id]);
            $this->db->delete('service_addons', ['id' => $id]);
        });
    }

    private function authorize(int $businessId): void
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'addons');
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM service_addons WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row !== false ? $row : throw ApiException::notFound(sprintf('No query results for model [App\\Models\\ServiceAddon] %d', $id));
    }

    /** @return array<string, mixed> */
    private function show(int $businessId, int $id): array
    {
        $serviceIds = array_map('intval', $this->db->fetchFirstColumn('SELECT service_id FROM service_addon_service WHERE service_addon_id = ? ORDER BY service_id', [$id]));

        return self::toArray($this->find($businessId, $id), $serviceIds);
    }

    /**
     * A megadott szolgáltatások mind a vállalkozáséi legyenek.
     *
     * @return list<int>
     */
    private function serviceIds(int $businessId, ServiceAddonRequest $request): array
    {
        $given = array_values($request->serviceIds ?? []);
        foreach ($given as $i => $serviceId) {
            if (!is_int($serviceId) || $serviceId <= 0 || !$this->services->existsInBusiness($serviceId, $businessId)) {
                throw ApiException::field("service_ids.{$i}", 'A kiválasztott szolgáltatás érvénytelen.');
            }
        }

        return array_values(array_unique($given));
    }

    /** @param list<int> $serviceIds */
    private function syncServices(int $addonId, array $serviceIds): void
    {
        $this->db->delete('service_addon_service', ['service_addon_id' => $addonId]);
        foreach ($serviceIds as $serviceId) {
            $this->db->insert('service_addon_service', ['service_addon_id' => $addonId, 'service_id' => $serviceId]);
        }
    }

    /** @return array<string, mixed> */
    private function values(ServiceAddonRequest $r): array
    {
        return [
            'name' => $r->name,
            'description' => $r->description,
            'price_huf' => $r->priceHuf,
            'duration_minutes' => $r->durationMinutes,
            // $request->boolean('is_active', true) – elhagyva (módosításkor is) aktív.
            'is_active' => (int) ($r->isActive ?? true),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<int>            $serviceIds
     *
     * @return array<string, mixed>
     */
    private static function toArray(array $row, array $serviceIds): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'description' => $row['description'],
            'price_huf' => (int) $row['price_huf'],
            'duration_minutes' => (int) $row['duration_minutes'],
            'is_active' => (bool) $row['is_active'],
            'service_ids' => $serviceIds,
        ];
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
