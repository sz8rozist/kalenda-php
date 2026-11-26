<?php

declare(strict_types=1);

namespace App\Register;

use App\Activity\ActivityLogger;
use App\Http\ApiException;
use App\Invoicing\InvoicingService;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Mini-ERP: pénztár / napi zárás. A napi összesítő három forrásból áll: a kasszán rögzített mozgások (fizetési módonként);
 * az online előleg (csak tájékoztatás, nem a kassza része); a lefizetésre váró foglalások. Várt készpénz = nyitó készpénz +
 * készpénzes bevétel + befizetés − kivét; a nyitó készpénz az előző zárás leszámolt összege.
 * Átmeneti: a bizonylat-kiállítás (számlázás) a 5e fázisban kapcsolódik be.
 */
final class CashRegister
{
    private const LOGGED = ['kind', 'method', 'amount_huf', 'description', 'appointment_id', 'paid_at'];
    public const METHODS = ['cash', 'card', 'transfer', 'other'];
    public const KINDS = ['income', 'cash_in', 'cash_out'];

    public function __construct(
        private readonly RegisterRepository $repo,
        private readonly ClockInterface $clock,
        private readonly InvoicingService $invoicing,
        private readonly LoggerInterface $logger,
        private readonly ActivityLogger $activity,
    ) {
    }

    /** Lezárt nap pénztári tételei nem módosíthatók. */
    public function ensureDayOpen(int $businessId, string $date, string $field = 'register'): void
    {
        if ($this->repo->closureFor($businessId, $date) !== null) {
            throw ApiException::field($field, 'A(z) ' . (new \DateTimeImmutable($date))->format('Y. m. d.') . ' napi kassza már le van zárva – előbb oldd fel a zárást.');
        }
    }

    /**
     * Tétel rögzítése (a fizetés ideje alapból most).
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    public function record(array $values): array
    {
        $paidAt = $values['paid_at'] ?? $this->stamp();
        $values['paid_at'] = $paidAt;
        $this->ensureDayOpen((int) $values['business_id'], substr((string) $paidAt, 0, 10));
        $id = $this->repo->insertPayment($values, $this->stamp());
        $row = $this->repo->findPayment((int) $values['business_id'], $id) ?? [];
        $this->activity->record((int) $values['business_id'], 'created', 'Payment', $id, self::label($row), ActivityLogger::snapshot($row, self::LOGGED));

        return $row;
    }

    /**
     * Foglalás helyszíni lefizetése – alapértelmezésben a teljes még fizetendő összeg.
     *
     * @param array<string, mixed> $appointment
     *
     * @return array<string, mixed>
     */
    public function payAppointment(array $appointment, string $method, ?int $amount, ?int $userId): array
    {
        $due = $this->amountDue($appointment);
        if ($due <= 0) {
            throw ApiException::field('register', 'Ennél a foglalásnál nincs helyszínen fizetendő összeg.');
        }

        $payment = $this->record([
            'business_id' => $appointment['business_id'], 'kind' => 'income', 'method' => $method, 'amount_huf' => $amount ?? $due,
            'appointment_id' => $appointment['id'], 'staff_id' => $appointment['staff_id'],
            'description' => $this->repo->serviceName((int) $appointment['service_id']), 'recorded_by' => $userId,
        ]);

        // A helyszínen átvett összegről automatikusan bizonylat készül (ha a számlázás be van állítva); hiba esetén a tétel megmarad.
        try {
            $business = $this->invoicing->business((int) $appointment['business_id']);
            if ($business !== null && $this->invoicing->isAuto($business)) {
                $this->invoicing->issueForAppointment((int) $appointment['id'], (int) $payment['amount_huf'], $method, (int) $payment['id']);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Az automatikus bizonylat kiállítása sikertelen (foglalás {id}).', ['id' => $appointment['id'], 'exception' => $e]);
        }

        return $payment;
    }

    /** @param array<string, mixed> $payment */
    public function deletePayment(array $payment): ?string
    {
        $this->ensureDayOpen((int) $payment['business_id'], substr((string) $payment['paid_at'], 0, 10));
        // Ha a tételről már bizonylat készült, azt előbb sztornózzuk – ha a sztornó nem sikerül, a tétel sem törlődik, különben a
        // bizonylat pénz nélkül maradna érvényes.
        $cancelled = false;
        try {
            $cancelled = $this->invoicing->cancelDocumentsForPayment($payment, 'törölt pénztári tétel');
        } catch (\Throwable $e) {
            throw ApiException::field('register', 'A tételhez tartozó bizonylat sztornója nem sikerült, ezért a tétel nem törlődött: ' . $e->getMessage());
        }
        $this->repo->deletePayment((int) $payment['id']);
        $this->activity->record((int) $payment['business_id'], 'deleted', 'Payment', (int) $payment['id'], self::label($payment), ActivityLogger::snapshot($payment, self::LOGGED));
        if ($cancelled) {
            return 'A tételhez tartozó bizonylat sztornózva.';
        }
        if ($payment['customer_pass_id'] !== null || $payment['product_sale_id'] !== null) {
            // Az eladás maga (bérlet / termék) megmarad.
            return 'Az eladás megmaradt – ha az eladás sem történt meg, azt külön kezeld.';
        }

        return null;
    }

    /** Helyszínen még fizetendő: ár − online előleg − már rögzített. @param array<string, mixed> $appointment */
    public function amountDue(array $appointment): int
    {
        return max(0, self::payablePrice($appointment) - self::onlinePaidOf($appointment) - $this->repo->incomeForAppointment((int) $appointment['id']));
    }

    /**
     * A napi összesítő.
     *
     * @return array<string, mixed>
     */
    public function daySummary(int $businessId, string $date): array
    {
        $closure = $this->repo->closureFor($businessId, $date);
        $from = $date . ' 00:00:00';
        $to = (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d 00:00:00');
        $payments = $this->repo->day($businessId, $from, $to);

        $byMethod = array_fill_keys(self::METHODS, 0);
        $cashIn = $cashOut = 0;
        foreach ($payments as $p) {
            $amount = (int) $p['amount_huf'];
            match ($p['kind']) {
                'income' => $byMethod[$p['method']] = ($byMethod[$p['method']] ?? 0) + $amount,
                'cash_in' => $cashIn += $amount,
                'cash_out' => $cashOut += $amount,
                default => null,
            };
        }
        $opening = $closure !== null ? (int) $closure['opening_cash_huf'] : $this->repo->previousCountedCash($businessId, $date);

        return [
            'date' => $date, 'payments' => $payments, 'by_method' => $byMethod, 'income_total' => array_sum($byMethod),
            'online_total' => $this->repo->onlinePaid($businessId, $from, $to), 'cash_in' => $cashIn, 'cash_out' => $cashOut,
            'opening_cash' => $opening, 'expected_cash' => $opening + $byMethod['cash'] + $cashIn - $cashOut,
            'unpaid_appointments' => $closure !== null ? [] : $this->unpaidAppointments($businessId, $from, $to),
            'undocumented_income' => [], 'closure' => $closure,
        ];
    }

    /** @return array<string, mixed> */
    public function close(int $businessId, string $date, int $countedCash, ?string $note, ?int $userId): array
    {
        if ($date > $this->clock->now()->format('Y-m-d')) {
            throw ApiException::field('register', 'Jövőbeli nap nem zárható.');
        }
        $this->ensureDayOpen($businessId, $date);
        $summary = $this->daySummary($businessId, $date);
        $id = $this->repo->insertClosure([
            'business_id' => $businessId, 'date' => $date, 'opening_cash_huf' => $summary['opening_cash'], 'expected_cash_huf' => $summary['expected_cash'],
            'counted_cash_huf' => $countedCash, 'difference_huf' => $countedCash - $summary['expected_cash'],
            'totals' => json_encode([
                'by_method' => $summary['by_method'], 'income_total' => $summary['income_total'], 'online_total' => $summary['online_total'],
                'cash_in' => $summary['cash_in'], 'cash_out' => $summary['cash_out'],
            ]),
            'note' => $note, 'closed_by' => $userId,
        ], $this->stamp());

        return $this->repo->closureFor($businessId, $date) ?? ['id' => $id];
    }

    /** @param array<string, mixed> $p */
    private static function label(array $p): string
    {
        return match ($p['kind']) { 'cash_in' => 'Befizetés', 'cash_out' => 'Kivét', default => 'Bevétel' } . ': ' . number_format((int) $p['amount_huf'], 0, '', ' ') . ' Ft' . (($p['description'] ?? '') !== '' ? ' – ' . $p['description'] : '');
    }

    /** A helyszínen fizetendő ár: bérletesnél csak a kiegészítők, egyébként a teljes ár. @param array<string, mixed> $a */
    public static function payablePrice(array $a): int
    {
        return $a['customer_pass_id'] !== null ? (int) $a['addons_price_huf'] : (int) ($a['total_price_huf'] ?? 0);
    }

    /** @param array<string, mixed> $a */
    public static function onlinePaidOf(array $a): int
    {
        return $a['payment_status'] === 'paid' ? (int) ($a['payment_amount_huf'] ?? 0) : 0;
    }

    /** @return list<array<string, mixed>> */
    private function unpaidAppointments(int $businessId, string $from, string $to): array
    {
        $payable = $this->repo->payableAppointments($businessId, $from, $to);
        $recorded = $this->repo->incomeByAppointment(array_map(static fn (array $a) => (int) $a['id'], $payable));
        $result = [];
        foreach ($payable as $a) {
            $online = self::onlinePaidOf($a);
            $due = max(0, self::payablePrice($a) - $online - ($recorded[(int) $a['id']] ?? 0));
            if ($due <= 0) {
                continue;
            }
            $result[] = [
                'id' => (int) $a['id'], 'time' => substr((string) $a['starts_at'], 11, 5), 'customer' => $a['customer_name'], 'service' => $a['service_name'],
                'staff' => $a['staff_name'], 'total_price_huf' => (int) ($a['total_price_huf'] ?? 0), 'online_paid_huf' => $online, 'due_huf' => $due,
            ];
        }

        return $result;
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
