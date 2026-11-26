<?php

declare(strict_types=1);

namespace App\Business;

use App\Dto\Request\BusinessHoursRequest;
use App\Dto\Request\BusinessHourRow;
use App\Entity\BusinessHour;
use App\Http\ApiException;
use App\Repository\BusinessHourRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/** A heti nyitvatartás olvasása és mentése (0 = vasárnap … 6 = szombat). */
final class BusinessHoursService
{
    public function __construct(
        private readonly BusinessAccess $access,
        private readonly BusinessHourRepository $hours,
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<array{day_of_week: int, open_at: ?string, close_at: ?string, is_closed: bool}> */
    public function hours(int $businessId): array
    {
        $this->access->owned($businessId);

        return $this->read($businessId);
    }

    /** @return list<array{day_of_week: int, open_at: ?string, close_at: ?string, is_closed: bool}> */
    public function update(int $businessId, BusinessHoursRequest $request): array
    {
        $business = $this->access->owned($businessId);
        /** @var list<BusinessHourRow> $rows */
        $rows = array_values($request->hours ?? []);
        self::validate($rows);

        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        $existing = [];
        foreach ($this->hours->findForBusiness($businessId) as $hour) {
            $existing[$hour->getDayOfWeek()] = $hour;
        }

        // Szóló módban a nyitvatartás EGYBEN a tulajdonos munkaideje (nincs külön munkaidő-képernyő), a szabad
        // időpontok viszont a munkaidőből számolódnak – itt tartjuk szinkronban a kettőt.
        $soloStaffId = $business->isSolo()
            ? $this->db->fetchOne('SELECT id FROM staff WHERE business_id = ? ORDER BY id LIMIT 1', [$businessId])
            : false;

        $this->em->wrapInTransaction(function () use ($rows, $existing, $businessId, $soloStaffId, $now): void {
            foreach ($rows as $row) {
                $day = (int) $row->dayOfWeek;
                $closed = (bool) $row->isClosed;
                $open = $closed ? '00:00:00' : $row->openAt . ':00';
                $close = $closed ? '00:00:00' : $row->closeAt . ':00';

                $hour = $existing[$day] ?? new BusinessHour($businessId, $day, $now);
                $hour->set($open, $close, $closed, $now);
                $this->em->persist($hour);

                if ($soloStaffId !== false) {
                    $this->syncStaffHour((int) $soloStaffId, $day, $open, $close, $closed, $now);
                }
            }
            $this->em->flush();
        });

        return $this->read($businessId);
    }

    private function syncStaffHour(int $staffId, int $day, string $open, string $close, bool $closed, \DateTimeImmutable $now): void
    {
        $stamp = $now->format('Y-m-d H:i:s');
        $updated = $this->db->executeStatement(
            'UPDATE staff_hours SET start_at = ?, end_at = ?, is_day_off = ?, updated_at = ? WHERE staff_id = ? AND day_of_week = ?',
            [$open, $close, (int) $closed, $stamp, $staffId, $day],
        );
        if ($updated === 0 && $this->db->fetchOne('SELECT 1 FROM staff_hours WHERE staff_id = ? AND day_of_week = ?', [$staffId, $day]) === false) {
            $this->db->insert('staff_hours', [
                'uuid' => Uuid::v4()->toRfc4122(),
                'staff_id' => $staffId,
                'day_of_week' => $day,
                'start_at' => $open,
                'end_at' => $close,
                'is_day_off' => (int) $closed,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);
        }
    }

    /**
     * Egy nap csak egyszer szerepelhet; nyitva tartó napon a nyitás és a zárás kötelező, és a zárás a nyitás után van.
     *
     * @param list<BusinessHourRow> $rows
     */
    private static function validate(array $rows): void
    {
        $days = [];
        foreach ($rows as $i => $row) {
            if (isset($days[$row->dayOfWeek])) {
                throw ApiException::field("hours.{$i}.day_of_week", 'Ez a nap már szerepel a listában.');
            }
            $days[$row->dayOfWeek] = true;

            if (!$row->isClosed && ($row->openAt === null || $row->closeAt === null || strcmp($row->closeAt, $row->openAt) <= 0)) {
                throw ApiException::field("hours.{$i}.close_at", 'Nyitva tartó napon a nyitás és a zárás is kötelező, és a zárás a nyitás után legyen.');
            }
        }
    }

    /** @return list<array{day_of_week: int, open_at: ?string, close_at: ?string, is_closed: bool}> */
    private function read(int $businessId): array
    {
        return array_map(static fn (BusinessHour $h) => [
            'day_of_week' => $h->getDayOfWeek(),
            'open_at' => $h->isClosed() ? null : substr($h->getOpenAt(), 0, 5),
            'close_at' => $h->isClosed() ? null : substr($h->getCloseAt(), 0, 5),
            'is_closed' => $h->isClosed(),
        ], $this->hours->findForBusiness($businessId));
    }
}
