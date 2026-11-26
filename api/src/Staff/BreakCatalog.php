<?php

declare(strict_types=1);

namespace App\Staff;

use App\Business\BusinessAccess;
use App\Dto\Request\BreakRequest;
use App\Http\ApiException;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** Visszatérő heti szünetek (pl. ebédszünet) munkatársanként. */
final class BreakCatalog
{
    public function __construct(
        private readonly Connection $db,
        private readonly StaffRepository $staff,
        private readonly BusinessAccess $access,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<array{staff: array{id: int, name: string}, breaks: list<array<string, mixed>>}> */
    public function list(int $businessId): array
    {
        $this->access->owned($businessId);

        $result = [];
        foreach ($this->db->fetchAllAssociative('SELECT id, name FROM staff WHERE business_id = ? AND is_active = 1 ORDER BY id', [$businessId]) as $member) {
            $result[] = [
                'staff' => ['id' => (int) $member['id'], 'name' => $member['name']],
                'breaks' => array_map(
                    self::toArray(...),
                    $this->db->fetchAllAssociative('SELECT * FROM staff_breaks WHERE staff_id = ? ORDER BY day_of_week ASC, start_at ASC', [$member['id']]),
                ),
            ];
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function create(int $businessId, BreakRequest $request): array
    {
        $business = $this->access->owned($businessId);

        // Szóló módban nincs kit választani: staff_id nélkül a tulajdonosé.
        $staffId = $request->staffId;
        if ($staffId === null && $business->isSolo()) {
            $staffId = $this->staff->firstId($businessId);
        }
        if ($staffId === null) {
            throw ApiException::field('staff_id', 'A mező megadása kötelező.');
        }
        if (!$this->staff->existsInBusiness($staffId, $businessId)) {
            throw ApiException::field('staff_id', 'A kiválasztott munkatárs érvénytelen.');
        }
        if (strcmp((string) $request->endAt, (string) $request->startAt) <= 0) {
            throw ApiException::field('end_at', 'A szünet vége a kezdése után legyen.');
        }

        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $values = [
            'staff_id' => $staffId,
            'day_of_week' => $request->dayOfWeek,
            'start_at' => $request->startAt . ':00',
            'end_at' => $request->endAt . ':00',
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ];
        // Megnevezés nélkül az adatbázis alapértéke ("Szünet").
        if ($request->label !== null) {
            $values['label'] = $request->label;
        }
        $this->db->insert('staff_breaks', $values);

        return self::toArray($this->db->fetchAssociative('SELECT * FROM staff_breaks WHERE id = ?', [$this->db->lastInsertId()]) ?: []);
    }

    /** A szünet a munkatársen keresztül tartozik a vállalkozáshoz – a más vállalkozásé 404. */
    public function delete(int $businessId, int $breakId): void
    {
        $break = $this->db->fetchAssociative('SELECT * FROM staff_breaks WHERE id = ?', [$breakId]);
        if ($break === false) {
            throw ApiException::notFound(sprintf('No query results for model [App\\Models\\StaffBreak] %d', $breakId));
        }
        $this->access->owned($businessId);
        if (!$this->staff->existsInBusiness((int) $break['staff_id'], $businessId)) {
            throw ApiException::notFound('');
        }
        $this->db->delete('staff_breaks', ['id' => $breakId]);
    }

    /**
     * @param array<string, mixed> $b
     *
     * @return array<string, mixed>
     */
    private static function toArray(array $b): array
    {
        return [
            'id' => (int) $b['id'],
            'staff_id' => (int) $b['staff_id'],
            'day_of_week' => (int) $b['day_of_week'],
            'start_at' => substr((string) $b['start_at'], 0, 5),
            'end_at' => substr((string) $b['end_at'], 0, 5),
            'label' => $b['label'],
        ];
    }
}
