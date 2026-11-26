<?php

declare(strict_types=1);

namespace App\StaffPortal;

use App\Booking\AppointmentBooking;
use App\Booking\AppointmentMapper;
use App\Booking\AppointmentRepository;
use App\Booking\Availability;
use App\Booking\CalendarFeedService;
use App\Dto\Request\PortalClockOutRequest;
use App\Dto\Request\PortalLeaveRequestCreateRequest;
use App\Dto\Request\PortalRescheduleRequest;
use App\Dto\Request\PortalStatusRequest;
use App\Dto\Request\PortalUpdateProfileRequest;
use App\Http\ApiException;
use App\Security\CurrentUser;
use App\Staff\Leaves;
use App\Subscription\Plans;
use App\Timesheet\TimesheetService;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Munkatársi portál: az alkalmazotti fiók (amit a tulajdonos hozott létre) csak a SAJÁT foglalásait, szabadságait, munkaidejét
 * látja és kezeli. Idegen foglalásra / igénylésre 404 jön – a létezését se áruljuk el. A naptár-feed link a naptár-szinkron
 * fázisban jön (a profil `calendar_feed_url` mezője addig null).
 */
final class StaffPortalService
{
    private const MAX_CALENDAR_DAYS = 62;

    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly Connection $db,
        private readonly AppointmentRepository $appointments,
        private readonly AppointmentMapper $mapper,
        private readonly AppointmentBooking $booking,
        private readonly Availability $availability,
        private readonly Leaves $leaves,
        private readonly TimesheetService $timesheet,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
        private readonly CalendarFeedService $feeds,
    ) {
    }

    /** @return array<string, mixed> */
    public function dashboard(): array
    {
        $staff = $this->staff();
        $today = $this->clock->now()->format('Y-m-d 00:00:00');
        $business = $this->db->fetchAssociative('SELECT id, name, slug FROM businesses WHERE id = ?', [$staff['business_id']]) ?: throw ApiException::notFound();

        return [
            'staff' => $this->present($staff, false),
            'business' => [
                'id' => (int) $business['id'], 'name' => $business['name'], 'slug' => $business['slug'],
                'plan_features' => $this->plans->features($this->plans->planKey((int) $staff['business_id'])),
            ],
            'today_count' => $this->appointments->countLiveForStaff((int) $staff['id'], $today, (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d H:i:s')),
            'upcoming' => $this->withoutStaff($this->appointments->liveFromForStaff((int) $staff['id'], $today, 20)),
            'time_clock' => $this->timesheet->clockState((int) $staff['business_id'], (int) $staff['id']),
        ];
    }

    /**
     * Saját naptár egy legfeljebb 62 napos tartományra: foglalások + szabadnapok / zárvatartás.
     *
     * @return array<string, mixed>
     */
    public function calendar(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $staff = $this->staff();
        if ($to < $from) {
            throw ApiException::field('to', 'A záró dátum nem lehet korábbi a kezdő dátumnál.');
        }
        if ((int) $from->diff($to->setTime(23, 59, 59))->days > self::MAX_CALENDAR_DAYS) {
            throw new ApiException(422, sprintf('Legfeljebb %d napos időszak kérhető le egyszerre.', self::MAX_CALENDAR_DAYS));
        }

        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $rows = $this->appointments->inRangeForStaff((int) $staff['id'], $from->format('Y-m-d 00:00:00'), $to->format('Y-m-d 23:59:59'));
        $mapped = $this->withoutStaff($rows);
        foreach ($mapped as $i => $item) {
            $live = in_array($rows[$i]['status'], ['pending', 'confirmed'], true);
            $mapped[$i]['can_manage'] = $live && $rows[$i]['starts_at'] > $now;
        }

        $daysOff = array_map('intval', $this->db->fetchFirstColumn('SELECT day_of_week FROM staff_hours WHERE staff_id = ? AND is_day_off = 1', [$staff['id']]));
        $leaves = [];
        for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
            if (in_array(Availability::dayOfWeek($day), $daysOff, true)) {
                $leaves[] = ['date_from' => $day->format('Y-m-d'), 'date_to' => $day->format('Y-m-d'), 'reason' => 'Szabadnap', 'staff' => null];
            }
        }
        // Saját szabadságok + a vállalkozás zárvatartásai.
        foreach ($this->db->fetchAllAssociative(
            'SELECT * FROM leaves WHERE business_id = ? AND date_to >= ? AND date_from <= ? AND (staff_id IS NULL OR staff_id = ?) ORDER BY id',
            [$staff['business_id'], $from->format('Y-m-d'), $to->format('Y-m-d'), $staff['id']],
        ) as $l) {
            $leaves[] = [
                'date_from' => $l['date_from'], 'date_to' => $l['date_to'], 'staff' => null,
                'reason' => ($l['reason'] ?? '') === '' ? ($l['staff_id'] !== null ? 'Szabadság' : 'Zárva') : $l['reason'],
            ];
        }

        return ['appointments' => $mapped, 'leaves' => $leaves];
    }

    // ─── Saját foglalások kezelése ───────────────────────────

    /** @return array{appointment: array<string, mixed>, refunded: bool} */
    public function updateAppointmentStatus(int $id, PortalStatusRequest $request): array
    {
        $appointment = $this->ownAppointment($id);
        // Munkatárs általi lemondás = a vállalkozás mondja le: az online fizetés visszajár.
        $refunded = $this->booking->changeStatus($appointment, (string) $request->status, true);

        return ['appointment' => $this->body($id), 'refunded' => $refunded];
    }

    /** @return list<string> */
    public function rescheduleSlots(int $id, \DateTimeImmutable $date): array
    {
        $appointment = $this->ownAppointment($id);
        $service = $this->db->fetchAssociative('SELECT * FROM services WHERE id = ?', [$appointment['service_id']]) ?: throw ApiException::notFound();
        $staff = $this->db->fetchAssociative('SELECT * FROM staff WHERE id = ?', [$appointment['staff_id']]) ?: throw ApiException::notFound();

        $slots = $this->availability->availableSlots($staff, $service, $date, $this->booking->addonMinutes((int) $appointment['id']));
        // Ugyanarra a napra: a saját jelenlegi időpontja ne számítson foglaltnak.
        $own = substr((string) $appointment['starts_at'], 11, 5);
        if (substr((string) $appointment['starts_at'], 0, 10) === $date->format('Y-m-d') && !in_array($own, $slots, true)) {
            $slots[] = $own;
            sort($slots);
        }

        return array_values($slots);
    }

    /** @return array{appointment: array<string, mixed>, changed: bool} */
    public function reschedule(int $id, PortalRescheduleRequest $request): array
    {
        $appointment = $this->ownAppointment($id);
        $date = $request->date ?? throw ApiException::field('date', 'A mező megadása kötelező.');
        if ($date->format('Y-m-d') < $this->clock->now()->format('Y-m-d')) {
            throw ApiException::field('date', 'A dátum nem lehet múltbeli.');
        }
        $changed = $this->booking->rescheduleByBusiness($appointment, $date, (string) $request->time);

        return ['appointment' => $this->body($id), 'changed' => $changed];
    }

    // ─── Szabadság-igénylés ──────────────────────────────────

    /** @return list<array<string, mixed>> */
    public function leaveRequests(): array
    {
        return $this->leaves->requestsOfStaff((int) $this->staff()['id']);
    }

    /** @return array<string, mixed> */
    public function storeLeaveRequest(PortalLeaveRequestCreateRequest $request): array
    {
        return $this->leaves->requestAsStaff($this->staff(), (string) $request->dateFrom?->format('Y-m-d'), (string) $request->dateTo?->format('Y-m-d'), $request->reason);
    }

    /** @return array<string, mixed> */
    public function cancelLeaveRequest(int $id): array
    {
        return $this->leaves->cancelRequestOf($this->staff(), $id);
    }

    // ─── Munkaidő ────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function clockIn(): ?array
    {
        $staff = $this->staff();
        $this->timesheet->clockInSelf((int) $staff['business_id'], (int) $staff['id']);

        return $this->timesheet->clockState((int) $staff['business_id'], (int) $staff['id']);
    }

    /** @return array<string, mixed>|null */
    public function clockOut(?PortalClockOutRequest $request): ?array
    {
        $staff = $this->staff();
        $this->timesheet->clockOutSelf((int) $staff['business_id'], (int) $staff['id'], $request?->breakMinutes);

        return $this->timesheet->clockState((int) $staff['business_id'], (int) $staff['id']);
    }

    /** @return array<string, mixed> */
    public function timesheet(?string $month): array
    {
        $staff = $this->staff();

        return $this->timesheet->selfSummary((int) $staff['business_id'], (int) $staff['id'], $month);
    }

    // ─── Profil ──────────────────────────────────────────────

    /** Új naptár-feed token: a korábbi link megszűnik. */
    public function regenerateCalendarToken(): array
    {
        return ['calendar_feed_url' => $this->feeds->regenerateStaff((int) $this->staff()['id'])];
    }

    /** @return array<string, mixed> */
    public function profile(): array
    {
        return $this->present($this->staff(), true);
    }

    /**
     * @param list<string> $present a törzsben megadott mezők (a telefon / bemutatkozás null-lal törölhető)
     *
     * @return array<string, mixed>
     */
    public function updateProfile(PortalUpdateProfileRequest $request, array $present): array
    {
        $staff = $this->staff();
        $values = ['color' => $request->color];
        if (in_array('phone', $present, true)) {
            $values['phone'] = $request->phone === '' ? null : $request->phone;
        }
        if (in_array('bio', $present, true)) {
            $values['bio'] = $request->bio === '' ? null : $request->bio;
        }
        $this->db->update('staff', $values + ['updated_at' => $this->clock->now()->format('Y-m-d H:i:s')], ['id' => $staff['id']]);

        return $this->present($this->staff(), true);
    }

    // ─── Segédek ─────────────────────────────────────────────

    /** A bejelentkezett felhasználó munkatárs-profilja: a vállalkozás-tulajdonosok nem ide valók. @return array<string, mixed> */
    private function staff(): array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM staff WHERE user_id = ? ORDER BY id LIMIT 1', [$this->currentUser->user()->getId()]);

        return $row !== false ? $row : throw ApiException::forbidden('Ez a terület csak alkalmazotti fiókoknak elérhető.');
    }

    /** @return array<string, mixed> */
    private function ownAppointment(int $id): array
    {
        $staff = $this->staff();
        $appointment = $this->appointments->findById($id);
        if ($appointment === null || (int) $appointment['staff_id'] !== (int) $staff['id']) {
            throw new ApiException(404, '');
        }

        return $appointment;
    }

    /** @return array<string, mixed> */
    private function body(int $id): array
    {
        $fresh = $this->appointments->findById($id) ?? throw ApiException::notFound();

        return $this->withoutStaff([$fresh])[0];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function withoutStaff(array $rows): array
    {
        return array_map(static function (array $a): array {
            unset($a['staff']);

            return $a;
        }, $this->mapper->mapAll($rows));
    }

    /** @param array<string, mixed> $staff @return array<string, mixed> */
    private function present(array $staff, bool $withFeed): array
    {
        return [
            'id' => (int) $staff['id'], 'name' => $staff['name'], 'email' => $staff['email'], 'phone' => $staff['phone'], 'bio' => $staff['bio'], 'color' => $staff['color'],
        ] + ($withFeed ? ['calendar_feed_url' => $this->feeds->staffUrl((int) $staff['id'])] : []);
    }
}
