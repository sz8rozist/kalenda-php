<?php

declare(strict_types=1);

namespace App\Register;

use App\Business\BusinessAccess;
use App\Dto\Request\RegisterCloseRequest;
use App\Dto\Request\RegisterPayAppointmentRequest;
use App\Dto\Request\RegisterRecordPaymentRequest;
use App\Dto\Request\RegisterReopenRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Invoicing\InvoiceProviderException;
use App\Invoicing\InvoicingService;
use App\Security\CurrentUser;
use App\Subscription\Plans;
use Psr\Clock\ClockInterface;

/** Pénztár (csomag: register): napi forgalom, helyszíni fizetések, befizetés / kivét, napi zárás. */
final class RegisterService
{
    /** A bizonylat-kiállítás (számlázás) az 5e fázisban jön. */
    private const VAT_CODES = ['AAM', 'TAM', 'EU', '27%', '18%', '5%', '0%'];

    public function __construct(
        private readonly RegisterRepository $repo,
        private readonly CashRegister $register,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly CurrentUser $currentUser,
        private readonly ClockInterface $clock,
        private readonly InvoicingService $invoicing,
    ) {
    }

    /** Egy nap összesítője (alapértelmezés: ma) + az elmúlt napok zárásai. @return array<string, mixed> */
    public function day(int $businessId, ?string $requested): array
    {
        $this->authorize($businessId);
        $today = $this->clock->now()->format('Y-m-d');
        if ($requested !== null && \DateTimeImmutable::createFromFormat('!Y-m-d', $requested) === false) {
            throw ApiException::field('date', 'A mező értéke érvénytelen.');
        }
        $date = $requested ?? $today;
        $s = $this->register->daySummary($businessId, $date);

        return [
            'date' => $date,
            'is_today' => $date === $today,
            'summary' => [
                'date' => $date,
                'payments' => array_map(fn (array $p) => $this->payment($p, true), $s['payments']),
                'by_method' => $s['by_method'], 'income_total' => $s['income_total'], 'online_total' => $s['online_total'],
                'cash_in' => $s['cash_in'], 'cash_out' => $s['cash_out'], 'opening_cash' => $s['opening_cash'], 'expected_cash' => $s['expected_cash'],
                'unpaid_appointments' => array_map(static fn (array $u) => [
                    'id' => $u['id'], 'time' => $u['time'], 'customer' => $u['customer'], 'service' => $u['service'], 'staff' => $u['staff'],
                    'total_price_huf' => $u['total_price_huf'], 'online_paid_huf' => $u['online_paid_huf'], 'due_huf' => $u['due_huf'],
                ], $s['unpaid_appointments']),
                'undocumented_income' => $s['undocumented_income'],
                'closure' => $s['closure'] === null ? null : $this->closure($s['closure']),
            ],
            'recent_closures' => array_map(fn (array $c) => [
                'id' => (int) $c['id'], 'date' => $c['date'], 'counted_cash_huf' => (int) $c['counted_cash_huf'],
                'difference_huf' => (int) $c['difference_huf'], 'totals' => $this->totals($c),
            ], $this->repo->recentClosures($businessId, 10)),
            'invoicing_ready' => $this->invoicing->isReady($this->invoicing->business($businessId) ?? []),
            'vat_codes' => self::VAT_CODES,
            'default_vat' => (string) ($this->repo->businessSettings($businessId)['billingo_vat'] ?? '') ?: 'AAM',
        ];
    }

    /** Foglalás helyszíni lefizetése. @return array<string, mixed> */
    public function payAppointment(int $businessId, int $appointmentId, RegisterPayAppointmentRequest $request): array
    {
        $this->authorize($businessId);
        $appointment = $this->repo->findAppointment($businessId, $appointmentId) ?? throw ApiException::notFound('Nem található.');

        return $this->payment($this->register->payAppointment($appointment, (string) $request->method, $request->amountHuf, $this->currentUser->user()->getId()), false);
    }

    /** Egyéb bevétel, ill. kasszába befizetés / kivét. @return array<string, mixed> */
    public function record(int $businessId, RegisterRecordPaymentRequest $request): array
    {
        $this->authorize($businessId);
        $today = $this->clock->now()->format('Y-m-d');
        $date = $request->date?->format('Y-m-d');
        if ($date !== null && $date > $today) {
            throw ApiException::field('date', 'A dátum nem lehet jövőbeli.');
        }
        if ($request->issueDocument === true && trim((string) $request->customerName) === '') {
            throw ApiException::field('customer_name', 'A mező megadása kötelező.');
        }
        $kind = (string) $request->kind;
        // Befizetés / kivét mindig készpénz – a kassza fiókjáról szól.
        $method = $kind !== 'income' ? 'cash' : (string) $request->method;
        // Múltbeli napra (utólagos rögzítés) a nap végére, ma a mostani időre.
        $paidAt = $date === null || $date === $today ? $this->clock->now()->format('Y-m-d H:i:s') : $date . ' 23:59:00';

        // A zárt napot a bizonylat kiállítása ELŐTT ellenőrizzük – különben kimenne egy bizonylat egy tételhez, ami nem rögzíthető.
        $this->register->ensureDayOpen($businessId, substr($paidAt, 0, 10));
        $document = null;
        if ($kind === 'income' && $request->issueDocument === true) {
            try {
                $document = $this->invoicing->issueOtherIncome($businessId, (string) $request->customerName, $request->customerEmail, $request->description ?? 'Egyéb bevétel', (int) $request->amountHuf, $request->vat, $method);
            } catch (InvoiceProviderException $e) {
                throw new ApiException(502, 'A bizonylat kiállítása nem sikerült, a tétel nem lett rögzítve: ' . $e->getMessage());
            }
        }
        $payment = $this->register->record([
            'business_id' => $businessId, 'kind' => $kind, 'method' => $method, 'amount_huf' => $request->amountHuf,
            'standalone_invoice_id' => $document['id'] ?? null,
            'description' => $request->description, 'recorded_by' => $this->currentUser->user()->getId(), 'paid_at' => $paidAt,
        ]);

        return ['payment' => $this->payment($payment, false), 'document' => $document === null ? null : ['id' => (int) $document['id'], 'number' => $document['number'], 'kind' => $document['kind']]];
    }

    /** @return array<string, mixed> */
    public function delete(int $businessId, int $id): array
    {
        $this->authorize($businessId);
        $payment = $this->repo->findPayment($businessId, $id) ?? throw ApiException::notFound('Nem található.');

        return ['note' => $this->register->deletePayment($payment)];
    }

    /** @return array<string, mixed> */
    public function close(int $businessId, RegisterCloseRequest $request): array
    {
        $this->authorize($businessId);

        return $this->closure($this->register->close($businessId, $request->date->format('Y-m-d'), (int) $request->countedCashHuf, $request->note, $this->currentUser->user()->getId()));
    }

    /** @return array<string, mixed> */
    public function reopen(int $businessId, RegisterReopenRequest $request): array
    {
        $this->authorize($businessId);
        $this->repo->reopen($businessId, $request->date->format('Y-m-d'));

        return ['date' => $request->date->format('Y-m-d')];
    }

    private function authorize(int $businessId): void
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'register');
    }

    /**
     * @param array<string, mixed> $p
     *
     * @return array<string, mixed>
     */
    private function payment(array $p, bool $withRelations): array
    {
        $data = [
            'id' => (int) $p['id'], 'business_id' => (int) $p['business_id'], 'kind' => $p['kind'], 'method' => $p['method'], 'amount_huf' => (int) $p['amount_huf'],
            'appointment_id' => $this->int($p['appointment_id']), 'product_sale_id' => $this->int($p['product_sale_id']),
            'customer_pass_id' => $this->int($p['customer_pass_id']), 'standalone_invoice_id' => $this->int($p['standalone_invoice_id']),
            'description' => $p['description'], 'staff_id' => $this->int($p['staff_id']), 'recorded_by' => $this->int($p['recorded_by']),
            'paid_at' => ApiDates::local(new \DateTimeImmutable($p['paid_at'])),
            'created_at' => $p['created_at'] === null ? null : ApiDates::local(new \DateTimeImmutable($p['created_at'])),
            'updated_at' => $p['updated_at'] === null ? null : ApiDates::local(new \DateTimeImmutable($p['updated_at'])),
        ];
        if ($withRelations) {
            if ($p['appointment_id'] !== null) {
                $a = $this->repo->findAppointment((int) $p['business_id'], (int) $p['appointment_id']);
                if ($a !== null) {
                    $data['appointment'] = ['id' => (int) $a['id'], 'customer_id' => $this->int($a['customer_id']), 'customer' => $a['customer_id'] === null ? null : $this->repo->customerRef((int) $a['customer_id'])];
                }
            }
            if ($p['staff_id'] !== null) {
                $data['staff'] = $this->repo->staffRef((int) $p['staff_id']);
            }
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $c
     *
     * @return array<string, mixed>
     */
    private function closure(array $c): array
    {
        return [
            'id' => (int) $c['id'], 'business_id' => (int) ($c['business_id'] ?? 0), 'date' => $c['date'], 'opening_cash_huf' => (int) $c['opening_cash_huf'],
            'expected_cash_huf' => (int) $c['expected_cash_huf'], 'counted_cash_huf' => (int) $c['counted_cash_huf'], 'difference_huf' => (int) $c['difference_huf'],
            'totals' => $this->totals($c), 'note' => $c['note'], 'closed_by' => $this->int($c['closed_by']),
            'created_at' => $c['created_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($c['created_at'])),
            'updated_at' => $c['updated_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($c['updated_at'])),
        ];
    }

    /**
     * @param array<string, mixed> $c
     *
     * @return array<string, mixed>
     */
    private function totals(array $c): array
    {
        $raw = json_decode((string) $c['totals'], true);
        $raw = is_array($raw) ? $raw : [];

        return [
            'by_method' => (object) array_map('intval', is_array($raw['by_method'] ?? null) ? $raw['by_method'] : []),
            'income_total' => (int) ($raw['income_total'] ?? 0), 'online_total' => (int) ($raw['online_total'] ?? 0),
            'cash_in' => (int) ($raw['cash_in'] ?? 0), 'cash_out' => (int) ($raw['cash_out'] ?? 0),
        ];
    }

    private function int(mixed $v): ?int
    {
        return $v === null ? null : (int) $v;
    }
}
