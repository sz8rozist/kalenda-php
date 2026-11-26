<?php

declare(strict_types=1);

namespace App\Timesheet;

use App\Business\BusinessAccess;
use App\Business\BusinessNotifications;
use App\Dto\Request\StaffPayRequest;
use App\Dto\Request\TimeEntrySaveRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Security\CurrentUser;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Munkaidő és bér (csomag: timesheet): kicsekkolás / manuális műszakok, havi összesítő (tervezett / csekkolt / foglalások szerinti
 * óra, becsült bér, jutalék), havi zárás pillanatképpel, a bér kiadásként könyvelése. Az elfelejtett kicsekkolás értesítője
 * (`notifyStaleOpenShifts`) az ütemező fázisában kapcsolódik be.
 */
final class TimesheetService
{
    public const STALE_AFTER_HOURS = 14;

    public function __construct(
        private readonly TimesheetRepository $repo,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly CurrentUser $currentUser,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly BusinessNotifications $notifications,
    ) {
    }

    /** @return array<string, mixed> */
    public function list(int $businessId, ?string $month, ?int $staffId, int $page, int $size): array
    {
        $this->authorize($businessId);
        $start = $this->monthStart($month);
        $end = $this->addMonth($start);
        $size = max(1, min(100, $size));
        $page = max(0, $page);
        $result = $this->repo->searchEntries($businessId, $staffId === 0 ? null : $staffId, $start . ' 00:00:00', $end . ' 00:00:00', $size, $page * $size);

        return [
            'entries' => [
                'content' => array_map($this->presentEntry(...), $result['rows']),
                'page' => ['size' => $size, 'number' => $page, 'totalElements' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)],
            ],
            'month' => substr($start, 0, 7),
            'summary' => $this->monthlySummary($businessId, $start),
            'staff_options' => array_map(static fn (array $s) => ['id' => (int) $s['id'], 'name' => $s['name'], 'is_active' => (bool) $s['is_active']], $this->repo->persons($businessId)),
        ];
    }

    /** @return array<string, mixed> */
    public function clockIn(int $businessId, int $staffId): array
    {
        $this->authorize($businessId);

        return $this->doClockIn($businessId, $staffId);
    }

    /** @return array<string, mixed> */
    public function clockOut(int $businessId, int $staffId, ?int $breakMinutes): array
    {
        $this->authorize($businessId);

        return $this->doClockOut($businessId, $staffId, $breakMinutes);
    }

    /** A munkatárs SAJÁT be-/kicsekkolása a portálról (a hívó már azonosította a munkatársat; a csomag-funkciót itt ellenőrizzük). @return array<string, mixed> */
    public function clockInSelf(int $businessId, int $staffId): array
    {
        $this->plans->requireFeature($businessId, 'timesheet');

        return $this->doClockIn($businessId, $staffId);
    }

    /** @return array<string, mixed> */
    public function clockOutSelf(int $businessId, int $staffId, ?int $breakMinutes): array
    {
        $this->plans->requireFeature($businessId, 'timesheet');

        return $this->doClockOut($businessId, $staffId, $breakMinutes);
    }

    /** A be-/kicsekkoló kártya állapota a portálon; null = a modul nem elérhető a csomagban. @return array{open_since: ?string, is_stale: bool}|null */
    public function clockState(int $businessId, int $staffId): ?array
    {
        if (!$this->plans->hasFeature($businessId, 'timesheet')) {
            return null;
        }
        $open = $this->repo->openEntry($staffId);

        return ['open_since' => $open === null ? null : ApiDates::local(new \DateTimeImmutable($open['clock_in_at'])), 'is_stale' => $open !== null && $this->isStale($open)];
    }

    /**
     * A munkatárs saját havi összesítője (portál "Munkaidőm").
     *
     * @return array<string, mixed>
     */
    public function selfSummary(int $businessId, int $staffId, ?string $month): array
    {
        $this->plans->requireFeature($businessId, 'timesheet');
        $start = $this->monthStart($month);
        $row = null;
        foreach ($this->monthlySummary($businessId, $start)['rows'] as $r) {
            if ((int) $r['staff_id'] === $staffId) {
                $row = $r;
                break;
            }
        }
        $entries = array_map(static fn (array $e) => [
            'id' => (int) $e['id'], 'clock_in_at' => ApiDates::local(new \DateTimeImmutable($e['clock_in_at'])),
            'clock_out_at' => $e['clock_out_at'] === null ? null : ApiDates::local(new \DateTimeImmutable($e['clock_out_at'])),
            'break_minutes' => (int) $e['break_minutes'], 'worked_minutes' => self::workedMinutes($e), 'note' => $e['note'],
        ], $this->repo->entriesOfStaff($staffId, $start . ' 00:00:00', $this->addMonth($start) . ' 00:00:00'));

        return [
            'month' => substr($start, 0, 7), 'entries' => $entries,
            'planned_minutes' => (int) ($row['planned_minutes'] ?? 0), 'clocked_minutes' => (int) ($row['clocked_minutes'] ?? 0),
            'appointment_minutes' => (int) ($row['appointment_minutes'] ?? 0),
            'time_clock' => $this->clockState($businessId, $staffId),
        ];
    }

    /** @return array<string, mixed> */
    private function doClockIn(int $businessId, int $staffId): array
    {
        $staff = $this->staff($businessId, $staffId);
        if ($this->repo->openEntry($staffId) !== null) {
            throw ApiException::field('clock', $staff['name'] . ' már be van csekkolva.');
        }
        $now = $this->clock->now();
        $this->ensureMonthOpen($businessId, $now->format('Y-m-d'), 'clock');
        $id = $this->repo->insertEntry([
            'business_id' => $businessId, 'staff_id' => $staffId, 'clock_in_at' => $now->format('Y-m-d H:i:00'), 'source' => 'clock', 'break_minutes' => 0,
        ], $this->stamp());

        return $this->presentEntry($this->repo->findEntry($businessId, $id) ?? []);
    }

    /** @return array<string, mixed> */
    private function doClockOut(int $businessId, int $staffId, ?int $breakMinutes): array
    {
        $staff = $this->staff($businessId, $staffId);
        $entry = $this->repo->openEntry($staffId) ?? throw ApiException::field('clock', $staff['name'] . ' jelenleg nincs becsekkolva.');
        $this->ensureMonthOpen($businessId, substr($entry['clock_in_at'], 0, 10), 'clock');
        $clockOut = $this->clock->now()->format('Y-m-d H:i:00');
        $shift = PayrollMath::diff($entry['clock_in_at'], $clockOut);
        $break = $breakMinutes ?? $this->scheduledBreakMinutes($staffId, $entry['clock_in_at'], $clockOut);
        $this->repo->updateEntry((int) $entry['id'], ['clock_out_at' => $clockOut, 'break_minutes' => min(max(0, $break), max(0, $shift))], $this->stamp());

        return $this->presentEntry($this->repo->findEntry($businessId, (int) $entry['id']) ?? []);
    }

    /** @return array<string, mixed> */
    public function save(int $businessId, ?int $id, TimeEntrySaveRequest $request): array
    {
        $this->authorize($businessId);
        $entry = $id === null ? null : ($this->repo->findEntry($businessId, $id) ?? throw ApiException::notFound('Nem található.'));
        if ($entry !== null) {
            $this->ensureMonthOpen($businessId, substr($entry['clock_in_at'], 0, 10), 'clock_in_at');
        }
        $in = $request->clockInAt?->format('Y-m-d H:i:s');
        $out = $request->clockOutAt?->format('Y-m-d H:i:s');
        $this->validateEntry($businessId, $id, (int) $request->staffId, (string) $in, (string) $out, (int) ($request->breakMinutes ?? 0));

        $values = ['staff_id' => $request->staffId, 'clock_in_at' => $in, 'clock_out_at' => $out, 'break_minutes' => $request->breakMinutes ?? 0];
        if ($request->note !== null) {
            $values['note'] = $request->note;
        }
        if ($entry === null) {
            $id = $this->repo->insertEntry($values + ['business_id' => $businessId, 'source' => 'manual'], $this->stamp());
        } else {
            $this->repo->updateEntry((int) $id, $values, $this->stamp());
        }

        return $this->presentEntry($this->repo->findEntry($businessId, (int) $id) ?? []);
    }

    public function delete(int $businessId, int $id): void
    {
        $this->authorize($businessId);
        $entry = $this->repo->findEntry($businessId, $id) ?? throw ApiException::notFound('Nem található.');
        $this->ensureMonthOpen($businessId, substr($entry['clock_in_at'], 0, 10), 'clock');
        $this->repo->deleteEntry($id);
    }

    /** @return array<string, mixed> */
    public function pay(int $businessId, int $staffId): array
    {
        $this->authorize($businessId);

        return $this->presentPay($this->staff($businessId, $staffId));
    }

    /**
     * @param list<string> $present
     *
     * @return array<string, mixed>
     */
    public function updatePay(int $businessId, int $staffId, StaffPayRequest $request, array $present): array
    {
        $this->authorize($businessId);
        $this->staff($businessId, $staffId);
        $values = ['hours_source' => $request->hoursSource];
        if ($request->payType === null || $request->payType === '') {
            $values += ['pay_type' => null, 'pay_rate_huf' => null];
        } else {
            if ($request->payRateHuf === null) {
                throw ApiException::field('pay_rate_huf', 'A bér összegét is meg kell adni.');
            }
            $values += ['pay_type' => $request->payType, 'pay_rate_huf' => $request->payRateHuf];
        }
        if (in_array('service_commission_percent', $present, true)) {
            $values['service_commission_percent'] = $request->serviceCommissionPercent;
        }
        if (in_array('product_commission_percent', $present, true)) {
            $values['product_commission_percent'] = $request->productCommissionPercent;
        }
        $this->repo->updateStaff($staffId, $values, $this->stamp());

        return $this->presentPay($this->staff($businessId, $staffId));
    }

    /** Havi összesítő CSV (pontosvesszővel, BOM-mal – Excelnek). @return array{content: string, file_name: string} */
    public function export(int $businessId, ?string $month): array
    {
        $business = $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'timesheet');
        $start = $this->monthStart($month);
        $summary = $this->monthlySummary($businessId, $start);
        $csv = "\u{FEFF}" . self::csvRow(['Munkatárs', 'Tervezett óra', 'Csekkolt óra', 'Foglalások alapján (óra)', 'Elszámolt óra', 'Óraszám forrása', 'Bér típusa', 'Bér-alap (Ft)', 'Alapbér (Ft)', 'Jutalék (Ft)', 'Becsült bruttó bér (Ft)']);
        foreach ($summary['rows'] as $r) {
            $csv .= self::csvRow([
                $r['name'], self::hours($r['planned_minutes']), self::hours($r['clocked_minutes']), self::hours($r['appointment_minutes']), self::hours($r['worked_minutes']),
                $r['hours_source'] === 'appointments' ? 'foglalások' : 'csekkolás',
                match ($r['pay_type']) { 'hourly' => 'órabér', 'monthly' => 'havi fix', default => '' },
                $r['pay_rate_huf'], $r['base_pay_huf'], $r['commission_huf'], $r['estimated_pay_huf'],
            ]);
        }
        $t = $summary['totals'];
        $csv .= self::csvRow(['Összesen', self::hours($t['planned_minutes']), '', '', self::hours($t['worked_minutes']), '', '', '', '', '', $t['estimated_pay_huf']]);

        return ['content' => $csv, 'file_name' => 'kalenda-munkaido-' . $business->getSlug() . '-' . substr($start, 0, 7) . '.csv'];
    }

    /** A hónap béreinek kiadásként könyvelése (a hónap utolsó napjára; ami már szerepel, azt kihagyja). @return array<string, int> */
    public function bookExpenses(int $businessId, ?string $month): array
    {
        $this->authorize($businessId);
        $start = $this->monthStart($month);
        $expenseDate = (new \DateTimeImmutable($this->addMonth($start)))->modify('-1 day')->format('Y-m-d');
        $rows = $this->monthlySummary($businessId, $start)['rows'];

        return $this->db->transactional(function () use ($businessId, $rows, $expenseDate): array {
            $this->repo->lockBusiness($businessId);
            $created = $skipped = 0;
            foreach ($rows as $row) {
                $pay = $row['estimated_pay_huf'];
                if ($pay === null || $pay === 0) {
                    continue;
                }
                if ($this->repo->payrollExpenseExists($businessId, $row['name'], $expenseDate)) {
                    ++$skipped;
                    continue;
                }
                $this->repo->insertPayrollExpense($businessId, $pay, $expenseDate, $row['name'], $this->stamp());
                ++$created;
            }

            return ['created' => $created, 'skipped' => $skipped];
        });
    }

    /** @return array<string, mixed> */
    public function close(int $businessId, string $month): array
    {
        $this->authorize($businessId);
        $start = $this->monthStart($month);
        $to = $this->addMonth($start);
        if ($this->clock->now()->format('Y-m-d H:i:s') < $to . ' 00:00:00') {
            throw ApiException::field('month', 'Csak már véget ért hónap zárható le.');
        }
        if ($this->repo->closure($businessId, $start) !== null) {
            throw ApiException::field('month', 'Ez a hónap már le van zárva.');
        }
        if ($this->repo->hasOpenEntry($businessId, $start . ' 00:00:00', $to . ' 00:00:00')) {
            throw ApiException::field('month', 'A hónapban van még le nem zárt műszak – előbb zárd le a kicsekkolás idejével.');
        }
        $snapshot = $this->liveSnapshot($businessId, $start);
        $this->repo->insertClosure([
            'business_id' => $businessId, 'month' => $start, 'summary' => json_encode($snapshot), 'closed_by' => $this->currentUser->user()->getId(),
        ], $this->stamp());
        $closure = $this->repo->closure($businessId, $start) ?? [];

        return [
            'id' => (int) $closure['id'], 'business_id' => $businessId, 'month' => ApiDates::utc(new \DateTimeImmutable($start)), 'summary' => $snapshot,
            'closed_by' => $closure['closed_by'] === null ? null : (int) $closure['closed_by'],
            'created_at' => ApiDates::utc(new \DateTimeImmutable($closure['created_at'])), 'updated_at' => ApiDates::utc(new \DateTimeImmutable($closure['updated_at'])),
        ];
    }

    /** @return array<string, string> */
    public function reopen(int $businessId, string $month): array
    {
        $this->authorize($businessId);
        $start = $this->monthStart($month);
        $this->repo->deleteClosure($businessId, $start);

        return ['month' => substr($start, 0, 7)];
    }

    /** Az elfelejtett (14 órája nyitott) műszakokról értesítő a vállalkozónak, műszakonként egyszer (az ütemező hívja). */
    public function notifyStaleOpenShifts(): int
    {
        $stale = $this->repo->staleUnnotified($this->clock->now()->modify('-' . self::STALE_AFTER_HOURS . ' hours')->format('Y-m-d H:i:s'));
        foreach ($stale as $entry) {
            $staff = $this->repo->findStaff((int) $entry['business_id'], (int) $entry['staff_id']);
            $this->notifications->notify(
                (int) $entry['business_id'],
                'timesheet_open_shift',
                ($staff['name'] ?? '') . ' ' . (new \DateTimeImmutable($entry['clock_in_at']))->format('m. d. H:i') . ' óta be van csekkolva – lehet, hogy elfelejtett kicsekkolni.',
                '/business/' . $entry['business_id'] . '/timesheet?month=' . substr((string) $entry['clock_in_at'], 0, 7),
            );
            $this->repo->updateEntry((int) $entry['id'], ['stale_notified_at' => $this->stamp()], $this->stamp());
        }

        return count($stale);
    }

    /** A hónap becsült bérköltsége (riportokhoz); null, ha nincs adat. */
    public function estimatedMonthlyPay(int $businessId, string $monthStart): ?int
    {
        $start = substr($monthStart, 0, 8) . '01';
        $summary = $this->monthlySummary($businessId, $start);

        return $summary['totals']['estimated_pay_huf'] ?? null;
    }

    /**
     * Várható bérköltség a beosztás alapján az időszakra (cash-flow előrejelzés): havi fixnél időarányosan, órabérnél a tervezett
     * órák alapján.
     */
    public function projectedPayroll(int $businessId, string $startDate, string $endDate): int
    {
        $closedWeekdays = $this->repo->closedWeekdays($businessId);
        $leaves = $this->repo->leavesOverlapping($businessId, $startDate, $endDate);
        $staffList = $this->repo->activePaidStaff($businessId);
        $ids = array_map(static fn (array $s) => (int) $s['id'], $staffList);
        $hours = $this->repo->hoursOf($ids);
        $breaks = $this->repo->breaksOf($ids);
        $monthDays = (int) (new \DateTimeImmutable($startDate))->format('t');
        $total = 0;
        foreach ($staffList as $staff) {
            $rate = (int) ($staff['pay_rate_huf'] ?? 0);
            if ($staff['pay_type'] === 'monthly') {
                $days = (int) ((strtotime($endDate . ' UTC') - strtotime($startDate . ' UTC')) / 86400) + 1;
                $total += (int) round($rate * $days / $monthDays);
            } else {
                $planned = PayrollMath::plannedMinutes($staff, $hours[(int) $staff['id']] ?? [], $breaks[(int) $staff['id']] ?? [], $startDate, $endDate, $closedWeekdays, $leaves);
                $total += (int) round($planned / 60 * $rate);
            }
        }

        return $total;
    }

    /** Lezárt hónapra a pillanatkép, egyébként élő számítás. @return array{rows: list<array<string, mixed>>, totals: array<string, int>, closed_at: ?string} */
    private function monthlySummary(int $businessId, string $start): array
    {
        $closure = $this->repo->closure($businessId, $start);
        if ($closure !== null) {
            $snapshot = json_decode((string) $closure['summary'], true) ?: ['rows' => [], 'totals' => []];

            return ['rows' => $snapshot['rows'] ?? [], 'totals' => $snapshot['totals'] ?? [], 'closed_at' => ApiDates::local(new \DateTimeImmutable($closure['created_at']))];
        }

        return $this->liveSnapshot($businessId, $start) + ['closed_at' => null];
    }

    /** @return array{rows: list<array<string, mixed>>, totals: array<string, int>} */
    private function liveSnapshot(int $businessId, string $start): array
    {
        $end = (new \DateTimeImmutable($this->addMonth($start)))->modify('-1 day')->format('Y-m-d');
        $from = $start . ' 00:00:00';
        $to = $this->addMonth($start) . ' 00:00:00';
        $now = $this->clock->now()->format('Y-m-d H:i:s');

        $staffList = $this->repo->persons($businessId);
        $ids = array_map(static fn (array $s) => (int) $s['id'], $staffList);
        $hours = $this->repo->hoursOf($ids);
        $breaks = $this->repo->breaksOf($ids);
        $closedWeekdays = $this->repo->closedWeekdays($businessId);
        $leaves = $this->repo->leavesOverlapping($businessId, $start, $end);
        $entriesByStaff = $this->repo->entriesInRange($businessId, $from, $to);
        $appointments = $this->repo->workedAppointments($businessId, $from, $to, $now);
        $productRevenue = $this->repo->productRevenueByStaff($businessId, $from, $to);

        $rows = [];
        foreach ($staffList as $staff) {
            $id = (int) $staff['id'];
            $entries = $entriesByStaff[$id] ?? [];
            if (!(bool) $staff['is_active'] && $entries === []) {
                continue;
            }
            $spans = $appointments[$id] ?? [];
            $open = null;
            foreach ($entries as $e) {
                if ($e['clock_out_at'] === null) {
                    $open = $e;
                    break;
                }
            }
            $planned = PayrollMath::plannedMinutes($staff, $hours[$id] ?? [], $breaks[$id] ?? [], $start, $end, $closedWeekdays, $leaves);
            $clocked = array_sum(array_map(static fn (array $e) => self::workedMinutes($e) ?? 0, $entries));
            $fromAppointments = PayrollMath::mergedMinutes($spans);
            $source = ($staff['hours_source'] ?? '') === '' ? 'clock' : $staff['hours_source'];
            $worked = $source === 'appointments' ? $fromAppointments : $clocked;
            $serviceRevenue = array_sum(array_column($spans, 'price'));
            $productSales = $productRevenue[$id] ?? 0;
            $commission = PayrollMath::commission($staff, $serviceRevenue, $productSales);
            $basePay = PayrollMath::estimatePay($staff, $worked);
            $estimated = $basePay === null && $commission === null ? null : ($basePay ?? 0) + ($commission ?? 0);
            $stale = $open !== null && $this->isStale($open);

            $rows[] = [
                'staff_id' => $id, 'name' => $staff['name'], 'color' => $staff['color'], 'is_active' => (bool) $staff['is_active'], 'has_login' => $staff['user_id'] !== null,
                'pay_type' => $staff['pay_type'], 'pay_rate_huf' => $staff['pay_rate_huf'] === null ? null : (int) $staff['pay_rate_huf'], 'hours_source' => $source,
                'planned_minutes' => $planned, 'clocked_minutes' => $clocked, 'appointment_minutes' => $fromAppointments, 'worked_minutes' => $worked,
                'shift_count' => count(array_filter($entries, static fn (array $e) => $e['clock_out_at'] !== null)),
                'open_since' => $open === null ? null : ApiDates::local(new \DateTimeImmutable($open['clock_in_at'])), 'open_entry_id' => $open === null ? null : (int) $open['id'],
                'open_is_stale' => $stale,
                // A beosztáshoz mért többlet – beosztás nélkül nincs mihez mérni.
                'overtime_minutes' => $planned > 0 ? max(0, $worked - $planned) : 0,
                'service_commission_percent' => $staff['service_commission_percent'] === null ? null : (float) $staff['service_commission_percent'],
                'product_commission_percent' => $staff['product_commission_percent'] === null ? null : (float) $staff['product_commission_percent'],
                'service_revenue_huf' => $serviceRevenue, 'product_revenue_huf' => $productSales,
                'base_pay_huf' => $basePay, 'commission_huf' => $commission, 'estimated_pay_huf' => $estimated,
                'effective_hourly_huf' => PayrollMath::effectiveHourly($basePay, $worked),
            ];
        }

        return [
            'rows' => $rows,
            'totals' => [
                'planned_minutes' => array_sum(array_column($rows, 'planned_minutes')), 'worked_minutes' => array_sum(array_column($rows, 'worked_minutes')),
                'estimated_pay_huf' => array_sum(array_map(static fn (array $r) => $r['estimated_pay_huf'] ?? 0, $rows)),
                'missing_pay_setup' => count(array_filter($rows, static fn (array $r) => $r['estimated_pay_huf'] === null)),
                'overtime_minutes' => array_sum(array_column($rows, 'overtime_minutes')),
                'stale_open_count' => count(array_filter($rows, static fn (array $r) => $r['open_is_stale'])),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $e
     *
     * @return array<string, mixed>
     */
    private function presentEntry(array $e): array
    {
        $staff = $this->repo->findStaff((int) $e['business_id'], (int) $e['staff_id']);

        return [
            'id' => (int) $e['id'], 'staff' => $staff === null ? null : ['id' => (int) $staff['id'], 'name' => $staff['name'], 'color' => $staff['color']],
            'clock_in_at' => ApiDates::local(new \DateTimeImmutable($e['clock_in_at'])),
            'clock_out_at' => $e['clock_out_at'] === null ? null : ApiDates::local(new \DateTimeImmutable($e['clock_out_at'])),
            'break_minutes' => (int) $e['break_minutes'], 'worked_minutes' => self::workedMinutes($e), 'is_stale' => $this->isStale($e),
            'source' => $e['source'], 'note' => $e['note'],
        ];
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array<string, mixed>
     */
    private function presentPay(array $s): array
    {
        return [
            'staff_id' => (int) $s['id'], 'pay_type' => $s['pay_type'], 'pay_rate_huf' => $s['pay_rate_huf'] === null ? null : (int) $s['pay_rate_huf'],
            'hours_source' => $s['hours_source'],
            'service_commission_percent' => $s['service_commission_percent'] === null ? null : (float) $s['service_commission_percent'],
            'product_commission_percent' => $s['product_commission_percent'] === null ? null : (float) $s['product_commission_percent'],
        ];
    }

    /** @param array<string, mixed> $e */
    public static function workedMinutes(array $e): ?int
    {
        if ($e['clock_out_at'] === null) {
            return null;
        }

        return max(0, PayrollMath::diff($e['clock_in_at'], $e['clock_out_at']) - (int) $e['break_minutes']);
    }

    /** @param array<string, mixed> $e */
    private function isStale(array $e): bool
    {
        return $e['clock_out_at'] === null && $e['clock_in_at'] < $this->clock->now()->modify('-' . self::STALE_AFTER_HOURS . ' hours')->format('Y-m-d H:i:s');
    }

    private function scheduledBreakMinutes(int $staffId, string $from, string $to): int
    {
        $total = 0;
        $breaks = $this->repo->breaksFor($staffId);
        for ($day = new \DateTimeImmutable(substr($from, 0, 10)), $last = new \DateTimeImmutable(substr($to, 0, 10)); $day <= $last; $day = $day->modify('+1 day')) {
            $dow = (int) $day->format('w');
            foreach ($breaks as $b) {
                if ((int) $b['day_of_week'] !== $dow) {
                    continue;
                }
                $bs = max($day->format('Y-m-d') . ' ' . $b['start_at'], $from);
                $be = min($day->format('Y-m-d') . ' ' . $b['end_at'], $to);
                $total += max(0, PayrollMath::diff($bs, $be));
            }
        }

        return $total;
    }

    private function validateEntry(int $businessId, ?int $entryId, int $staffId, string $in, string $out, int $break): void
    {
        if ($this->repo->findStaff($businessId, $staffId) === null) {
            throw ApiException::field('staff_id', 'A kiválasztott munkatárs érvénytelen.');
        }
        $this->ensureMonthOpen($businessId, substr($in, 0, 10), 'clock_in_at');
        $minutes = PayrollMath::diff($in, $out);
        if ($minutes <= 0) {
            throw ApiException::field('clock_out_at', 'A kilépésnek a belépés után kell lennie.');
        }
        if ($minutes > 24 * 60) {
            throw ApiException::field('clock_out_at', 'Egy műszak legfeljebb 24 óra lehet.');
        }
        if ($break >= $minutes) {
            throw ApiException::field('break_minutes', 'A szünet nem lehet hosszabb, mint a műszak.');
        }
        if ($this->repo->overlaps($staffId, $entryId, $in, $out)) {
            throw ApiException::field('clock_in_at', 'Ez az idősáv átfed a munkatárs egy másik rögzített műszakjával.');
        }
    }

    private function ensureMonthOpen(int $businessId, string $date, string $field): void
    {
        $month = substr($date, 0, 8) . '01';
        if ($this->repo->closure($businessId, $month) !== null) {
            throw ApiException::field($field, 'A(z) ' . (new \DateTimeImmutable($month))->format('Y. m.') . ' hónap le van zárva – előbb oldd fel a lezárást.');
        }
    }

    /** @return array<string, mixed> */
    private function staff(int $businessId, int $id): array
    {
        return $this->repo->findStaff($businessId, $id) ?? throw ApiException::notFound('Nem található.');
    }

    private function monthStart(?string $month): string
    {
        if ($month === null || $month === '') {
            return $this->clock->now()->format('Y-m-01');
        }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            throw ApiException::field('month', 'A hónap formátuma ÉÉÉÉ-HH kell legyen.');
        }

        return $month . '-01';
    }

    private function addMonth(string $start): string
    {
        return (new \DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
    }

    /** @param list<mixed> $fields */
    private static function csvRow(array $fields): string
    {
        return implode(';', array_map(static function (mixed $f): string {
            $text = (string) $f;

            return preg_match('/[;"\\\\\s]/', $text) === 1 ? '"' . str_replace('"', '""', $text) . '"' : $text;
        }, $fields)) . "\n";
    }

    private static function hours(int $minutes): string
    {
        return str_replace('.', ',', number_format($minutes / 60, 2, '.', ''));
    }

    private function authorize(int $businessId): void
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'timesheet');
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
