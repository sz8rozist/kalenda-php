<?php

declare(strict_types=1);

namespace App\Waitlist;

use App\Business\BusinessAccess;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** A várólista a vállalkozó felületén: lista, kézi értesítés, eltávolítás (csomag: waitlist). */
final class WaitlistService
{
    public function __construct(
        private readonly WaitlistRepository $waitlist,
        private readonly Connection $db,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly WaitlistOffers $offers,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{entries: array{content: list<array<string, mixed>>, page: array<string, int>}, counts: array<string, int>}
     */
    public function list(int $businessId, ?string $status, ?int $serviceId, int $page, int $size): array
    {
        $this->authorize($businessId);
        $size = max(1, min(100, $size));
        $page = max(0, $page);
        $result = $this->waitlist->search($businessId, $status, $serviceId ?: null, $size, $page * $size);

        return [
            'entries' => [
                'content' => array_map($this->present(...), $result['rows']),
                'page' => ['size' => $size, 'number' => $page, 'totalElements' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)],
            ],
            'counts' => $this->waitlist->counts($businessId),
        ];
    }

    /** @return array<string, mixed> */
    public function notifyEntry(int $businessId, int $id): array
    {
        $this->authorize($businessId);
        $entry = $this->find($businessId, $id);
        if ($entry['status'] !== 'waiting') {
            throw ApiException::field('entry', 'Ez a bejegyzés már nem várakozó állapotú.');
        }

        $this->offers->sendNotification($entry);
        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $this->waitlist->update($id, ['status' => 'notified', 'notified_at' => $stamp], $stamp);

        return $this->present($this->find($businessId, $id));
    }

    /** @return array<string, mixed> */
    public function remove(int $businessId, int $id): array
    {
        $this->authorize($businessId);
        $this->find($businessId, $id);
        $this->waitlist->update($id, ['status' => 'expired'], $this->clock->now()->format('Y-m-d H:i:s'));

        return $this->present($this->find($businessId, $id));
    }

    private function authorize(int $businessId): void
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'waitlist');
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        return $this->waitlist->find($businessId, $id)
            ?? throw ApiException::notFound(sprintf('No query results for model [App\\Models\\Waitlist] %d', $id));
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return array<string, mixed>
     */
    private function present(array $entry): array
    {
        $service = $this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$entry['service_id']]);
        $staff = $entry['staff_id'] === null ? false : $this->db->fetchOne('SELECT name FROM staff WHERE id = ?', [$entry['staff_id']]);

        return [
            'id' => (int) $entry['id'],
            'status' => $entry['status'],
            'customer_name' => $entry['customer_name'],
            'customer_email' => $entry['customer_email'],
            'customer_phone' => $entry['customer_phone'],
            'preferred_date' => $entry['preferred_date'],
            'service' => $service === false ? null : ['id' => (int) $entry['service_id'], 'name' => $service],
            'staff' => $staff === false ? null : ['id' => (int) $entry['staff_id'], 'name' => $staff],
            'notified_at' => $entry['notified_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($entry['notified_at'])),
            'created_at' => $entry['created_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($entry['created_at'])),
        ];
    }
}
