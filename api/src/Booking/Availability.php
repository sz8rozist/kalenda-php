<?php

declare(strict_types=1);

namespace App\Booking;

use App\Offering\Rentals;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Szabad időpontok (a Laravel AvailabilityService). Figyelembe veszi: a vállalkozás heti zárvatartását és konkrét
 * zárvatartásait, a munkatárs szabadnapjait és szabadságait, munkaidejét, a nyitvatartást, a szüneteket és a
 * meglévő foglalásokat (a szolgáltatás puffereivel).
 *
 * A munkatárs és a szolgáltatás az adatbázis-sor (assoc tömb).
 */
final class Availability
{
    public const SLOT_STEP = 15;

    public function __construct(
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Szabad kezdési időpontok ("HH:mm") egy napra.
     *
     * @param array<string, mixed> $staff
     * @param array<string, mixed> $service
     *
     * @return list<string>
     */
    public function availableSlots(array $staff, array $service, \DateTimeImmutable $date, int $extraMinutes = 0): array
    {
        $times = [];
        foreach ($this->slotGrid($staff, $service, $date, $extraMinutes) as $slot) {
            if ($slot['available']) {
                $times[] = $slot['time'];
            }
        }

        return $times;
    }

    /**
     * A teljes napi rács MINDEN idősávjával, elérhetőségi jelöléssel. Ha a szolgáltatás hosszabb a 15 perces
     * rácsnál, egy foglalás a szomszédos rácspontokat is ténylegesen lefoglalja – a felület ezeket "Foglalt"-ként
     * mutatja, nem tünteti el (ezért kell a teljes rács).
     *
     * @param array<string, mixed> $staff
     * @param array<string, mixed> $service
     * @param int                  $extraMinutes foglaláskor választott kiegészítők plusz ideje
     *
     * @return list<array{time: string, available: bool}>
     */
    public function slotGrid(array $staff, array $service, \DateTimeImmutable $date, int $extraMinutes = 0): array
    {
        $grid = [];
        $day = $date->setTime(0, 0);
        $dow = self::dayOfWeek($day);
        $staffId = (int) $staff['id'];
        $businessId = (int) $staff['business_id'];

        // 1–2. Vállalkozás zárva / munkatárs szabadságon.
        if ($this->isBusinessClosed($businessId, $day) || $this->isStaffOnLeave($staffId, $day)) {
            return $grid;
        }

        // 3. Munkaidő (Staff::getWorkHoursFor).
        $work = $this->db->fetchAssociative('SELECT start_at, end_at FROM staff_hours WHERE staff_id = ? AND day_of_week = ? AND is_day_off = 0 ORDER BY id LIMIT 1', [$staffId, $dow]);
        if ($work === false) {
            return $grid;
        }

        // 4. Nyitvatartás.
        $businessDay = $this->db->fetchAssociative('SELECT is_closed FROM business_hours WHERE business_id = ? AND day_of_week = ? ORDER BY id LIMIT 1', [$businessId, $dow]);
        if ($businessDay === false || $businessDay['is_closed']) {
            return $grid;
        }

        // 5. Szünetek az adott napra.
        $breaks = $this->db->fetchAllAssociative('SELECT start_at, end_at FROM staff_breaks WHERE staff_id = ? AND day_of_week = ?', [$staffId, $dow]);

        // 6. Meglévő foglalások egyetlen lekérdezéssel az egész napra + az oktató csoportos alkalmai (akkor is foglaltak, ha még senki nem jelentkezett).
        $from = $day->format('Y-m-d H:i:s');
        $to = $day->modify('+1 day')->format('Y-m-d H:i:s');
        $busy = array_merge(
            $this->db->fetchAllAssociative("SELECT starts_at, ends_at FROM appointments WHERE staff_id = ? AND starts_at >= ? AND starts_at < ? AND status IN ('pending', 'confirmed')", [$staffId, $from, $to]),
            $this->db->fetchAllAssociative("SELECT starts_at, ends_at FROM group_sessions WHERE staff_id = ? AND status = 'scheduled' AND starts_at >= ? AND starts_at < ?", [$staffId, $from, $to]),
        );
        $busy = array_map(static fn (array $b) => [new \DateTimeImmutable($b['starts_at']), new \DateTimeImmutable($b['ends_at'])], $busy);

        // 7. Rács.
        $duration = (int) $service['duration_minutes'] + (int) $service['buffer_time_before'] + (int) $service['buffer_time_after'] + max(0, $extraMinutes);
        // Bérlésnél a szolgáltatás lépésköze (alapból 30 perc), különben a 15 perces rács.
        $step = $service['is_rental'] ? Rentals::step($service) : self::SLOT_STEP;
        $workEnd = (string) $work['end_at'];
        $current = $day->modify((string) $work['start_at']);

        // A Laravel a "H:i" alakot hasonlítja a "H:i:s" munkaidő-véghez (szövegként).
        while ($current->format('Y-m-d') === $day->format('Y-m-d') && strcmp($current->modify("+{$duration} minutes")->format('H:i'), $workEnd) <= 0) {
            $slotEnd = $current->modify("+{$duration} minutes");
            $slotStart = $current;

            // Szünetbe esik-e? (A kért napra számolva.)
            $inBreak = false;
            foreach ($breaks as $b) {
                if ($slotStart < $day->modify((string) $b['end_at']) && $slotEnd > $day->modify((string) $b['start_at'])) {
                    $inBreak = true;
                    break;
                }
            }

            // Intervallum-átfedés: meglévő.start < új.end ÉS meglévő.end > új.start.
            $conflict = false;
            if (!$inBreak) {
                foreach ($busy as [$bStart, $bEnd]) {
                    if ($bStart < $slotEnd && $bEnd > $slotStart) {
                        $conflict = true;
                        break;
                    }
                }
            }

            $grid[] = ['time' => $current->format('H:i'), 'available' => !$inBreak && !$conflict];
            $current = $current->modify("+{$step} minutes");
        }

        return $grid;
    }

    /** Heti zárvatartás (business_hours.is_closed) vagy konkrét dátumú, vállalkozás-szintű zárás. */
    public function isBusinessClosed(int $businessId, \DateTimeImmutable $date): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM business_hours WHERE business_id = ? AND day_of_week = ? AND is_closed = 1 LIMIT 1', [$businessId, self::dayOfWeek($date)]) !== false
            || $this->db->fetchOne('SELECT 1 FROM leaves WHERE business_id = ? AND staff_id IS NULL AND date_from <= ? AND date_to >= ? LIMIT 1', [$businessId, $date->format('Y-m-d'), $date->format('Y-m-d')]) !== false;
    }

    /** Heti szabadnap (staff_hours.is_day_off) vagy konkrét dátumú szabadság. */
    public function isStaffOnLeave(int $staffId, \DateTimeImmutable $date): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM staff_hours WHERE staff_id = ? AND day_of_week = ? AND is_day_off = 1 LIMIT 1', [$staffId, self::dayOfWeek($date)]) !== false
            || $this->db->fetchOne('SELECT 1 FROM leaves WHERE staff_id = ? AND date_from <= ? AND date_to >= ? LIMIT 1', [$staffId, $date->format('Y-m-d'), $date->format('Y-m-d')]) !== false;
    }

    /**
     * Havi nézet: minden naphoz, hogy múlt / zárva / van-e szabad időpont és hány. Kulcs: "yyyy-MM-dd".
     *
     * @param array<string, mixed> $staff
     * @param array<string, mixed> $service
     *
     * @return array<string, array{status: string, slots: int}>
     */
    public function monthAvailability(array $staff, array $service, int $year, int $month): array
    {
        $result = [];
        $today = new \DateTimeImmutable($this->clock->now()->format('Y-m-d'));
        for ($day = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)); (int) $day->format('n') === $month; $day = $day->modify('+1 day')) {
            $key = $day->format('Y-m-d');
            if ($day < $today) {
                $result[$key] = ['status' => 'past', 'slots' => 0];
            } elseif ($this->isBusinessClosed((int) $staff['business_id'], $day) || $this->isStaffOnLeave((int) $staff['id'], $day)) {
                $result[$key] = ['status' => 'closed', 'slots' => 0];
            } else {
                $count = count($this->availableSlots($staff, $service, $day));
                $result[$key] = ['status' => $count > 0 ? 'available' : 'full', 'slots' => $count];
            }
        }

        return $result;
    }

    /** 0 = vasárnap … 6 = szombat (a séma és a kliens számozása). */
    public static function dayOfWeek(\DateTimeImmutable $date): int
    {
        return (int) $date->format('w');
    }
}
