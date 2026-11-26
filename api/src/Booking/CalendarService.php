<?php

declare(strict_types=1);

namespace App\Booking;

use App\Business\BusinessAccess;
use App\Http\ApiDates;
use App\Http\ApiException;
use Doctrine\DBAL\Connection;

/**
 * Naptár-rács adatai egy időtartományra: foglalások, munkatársi szabadnapok és szabadságok, valamint a vállalkozás
 * zárvatartásai.
 */
final class CalendarService
{
    /** Egy kérés legfeljebb ennyi napot fedhet le (pl. hónap-rács + agenda). */
    private const MAX_DAYS = 62;

    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly Connection $db,
        private readonly BusinessAccess $access,
    ) {
    }

    /** @return array{appointments: list<array<string, mixed>>, leaves: list<array<string, mixed>>, closures: list<array<string, mixed>>} */
    public function calendar(int $businessId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $this->access->owned($businessId);
        if ($to < $from) {
            throw ApiException::field('to', 'A záró dátum nem lehet korábbi a kezdő dátumnál.');
        }
        // Carbon diffInDays(from 00:00, to 23:59:59) – egész napok.
        if ((int) $from->diff($to->setTime(23, 59, 59))->days > self::MAX_DAYS) {
            throw new ApiException(422, sprintf('Legfeljebb %d napos időszak kérhető le egyszerre.', self::MAX_DAYS));
        }

        $appointments = array_map(static fn (array $r) => [
            'id' => (int) $r['id'],
            'title' => ($r['customer_name'] ?? '') . ' – ' . $r['service_name'],
            // Helyi idő, időzóna-jelölés nélkül.
            'start' => ApiDates::local(new \DateTimeImmutable($r['starts_at'])),
            'end' => ApiDates::local(new \DateTimeImmutable($r['ends_at'])),
            'status' => $r['status'],
            'payment_status' => $r['payment_status'],
            'payment_amount_huf' => $r['payment_amount_huf'] === null ? null : (int) $r['payment_amount_huf'],
            'color' => $r['color'] ?? '#3b82f6',
            'service_id' => (int) $r['service_id'],
            'staff_id' => (int) $r['staff_id'],
            'customer_name' => $r['customer_name'],
        ], $this->appointments->calendarRows($businessId, $from->format('Y-m-d 00:00:00'), $to->format('Y-m-d 23:59:59')));

        $staff = $this->db->fetchAllAssociative('SELECT id, name FROM staff WHERE business_id = ? AND is_active = 1 ORDER BY id', [$businessId]);
        $daysOff = [];
        foreach ($staff as $member) {
            $daysOff[(int) $member['id']] = array_map('intval', $this->db->fetchFirstColumn('SELECT day_of_week FROM staff_hours WHERE staff_id = ? AND is_day_off = 1', [$member['id']]));
        }
        $closedDays = array_map('intval', $this->db->fetchFirstColumn('SELECT day_of_week FROM business_hours WHERE business_id = ? AND is_closed = 1', [$businessId]));

        $leaves = [];    // munkatárs nem dolgozik
        $closures = [];  // az egész vállalkozás zárva

        // Heti rend szerinti szabadnapok és zárvatartás, naponként kibontva.
        for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
            $dow = Availability::dayOfWeek($day);
            $date = $day->format('Y-m-d');
            foreach ($staff as $member) {
                if (in_array($dow, $daysOff[(int) $member['id']], true)) {
                    $leaves[] = ['date_from' => $date, 'date_to' => $date, 'reason' => 'Szabadnap', 'staff' => ['id' => (int) $member['id'], 'name' => $member['name']]];
                }
            }
            if (in_array($dow, $closedDays, true)) {
                $closures[] = ['date_from' => $date, 'date_to' => $date, 'reason' => 'Zárva (nyitvatartás szerint)'];
            }
        }

        // Konkrét dátumú szabadságok / zárvatartások.
        $staffNames = $this->db->fetchAllKeyValue('SELECT id, name FROM staff WHERE business_id = ?', [$businessId]);
        foreach ($this->db->fetchAllAssociative(
            'SELECT * FROM leaves WHERE business_id = ? AND date_to >= ? AND date_from <= ? ORDER BY id',
            [$businessId, $from->format('Y-m-d'), $to->format('Y-m-d')],
        ) as $leave) {
            $reason = ($leave['reason'] ?? '') === '' ? ($leave['staff_id'] !== null ? 'Szabadság' : 'Zárva') : $leave['reason'];
            if ($leave['staff_id'] !== null) {
                $leaves[] = [
                    'date_from' => $leave['date_from'], 'date_to' => $leave['date_to'], 'reason' => $reason,
                    'staff' => isset($staffNames[$leave['staff_id']]) ? ['id' => (int) $leave['staff_id'], 'name' => $staffNames[$leave['staff_id']]] : null,
                ];
            } else {
                $closures[] = ['date_from' => $leave['date_from'], 'date_to' => $leave['date_to'], 'reason' => $reason];
            }
        }

        return ['appointments' => $appointments, 'leaves' => $leaves, 'closures' => $closures];
    }
}
