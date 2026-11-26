<?php

declare(strict_types=1);

namespace App\Expenses;

use App\Activity\ActivityLogger;
use App\Business\BusinessAccess;
use App\Dto\Request\ExpenseSaveRequest;
use App\Http\ApiException;
use App\Media\PrivateStorage;
use App\Subscription\Plans;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Kiadások (csomag: expenses; havonta ismétlődőkkel). A bizonylatkép feltöltése a képtár (MinIO) fázisban jön:
 * addig a `has_receipt` mindig hamis. Az ismétlődő kiadások automatikus rögzítése az ütemező fázisában kapcsolódik be.
 */
final class ExpenseService
{
    private const LOGGED = ['category', 'amount_huf', 'expense_date', 'vendor', 'is_recurring'];
    public const CATEGORIES = ['bérleti_díj', 'anyagköltség', 'bér', 'marketing', 'egyéb'];
    private const TREND_MONTHS = 6;

    public function __construct(
        private readonly ExpenseRepository $expenses,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
        private readonly ActivityLogger $activity,
        private readonly PrivateStorage $storage,
    ) {
    }

    /** @return array<string, mixed> */
    public function list(int $businessId, ?string $category, ?string $vendor, ?string $from, ?string $to, int $page, int $size): array
    {
        $this->authorize($businessId);
        $size = max(1, min(100, $size));
        $page = max(0, $page);
        $result = $this->expenses->search(
            $businessId,
            $category === '' ? null : $category,
            $vendor === null || $vendor === '' ? null : '%' . addcslashes($vendor, '%_\\') . '%',
            $this->date($from, 'date_from'),
            $this->date($to, 'date_to'),
            $size,
            $page * $size,
        );

        return [
            'expenses' => [
                'content' => array_map($this->present(...), $result['rows']),
                'page' => ['size' => $size, 'number' => $page, 'totalElements' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)],
            ],
            'categories' => self::CATEGORIES,
        ];
    }

    /** @return array<string, mixed> */
    public function create(int $businessId, ExpenseSaveRequest $request, ?UploadedFile $receipt = null): array
    {
        $this->authorize($businessId);
        $values = $this->values($request);
        // A bizonylat előbb kerül a tárba: érvénytelen fájlnál a kiadás sem jön létre.
        if ($receipt !== null) {
            $values['receipt_path'] = $this->storage->store($receipt, 'receipts', 'receipt');
        }
        $id = $this->expenses->insert(['business_id' => $businessId] + $values + $this->recurrence($values['is_recurring'], $values['expense_date'], null), $this->stamp());
        $row = $this->find($businessId, $id);
        $this->activity->record($businessId, 'created', 'Expense', $id, self::label($row), ActivityLogger::snapshot($row, self::LOGGED));

        return $this->present($row);
    }

    /** @return array<string, mixed> */
    public function update(int $businessId, int $id, ExpenseSaveRequest $request): array
    {
        $this->authorize($businessId);
        $existing = $this->find($businessId, $id);
        $values = $this->values($request);
        $this->expenses->update($id, $values + $this->recurrence($values['is_recurring'], $values['expense_date'], $existing['next_occurrence_at']), $this->stamp());
        $row = $this->find($businessId, $id);
        $changes = ActivityLogger::diff($existing, $row, self::LOGGED);
        if ($changes !== []) {
            $this->activity->record($businessId, 'updated', 'Expense', $id, self::label($row), $changes);
        }

        return $this->present($row);
    }

    public function delete(int $businessId, int $id): void
    {
        $this->authorize($businessId);
        $row = $this->find($businessId, $id);
        $this->expenses->delete($id);
        $this->storage->delete($row['receipt_path'] ?? null);
        $this->activity->record($businessId, 'deleted', 'Expense', $id, self::label($row), ActivityLogger::snapshot($row, self::LOGGED));
    }

    // ─── Bizonylatkép ────────────────────────────────────────

    /** Feltöltés / csere. @return array<string, mixed> */
    public function uploadReceipt(int $businessId, int $id, ?UploadedFile $receipt): array
    {
        $this->authorize($businessId);
        $existing = $this->find($businessId, $id);
        $new = $this->storage->store($receipt, 'receipts', 'receipt');
        $this->expenses->update($id, ['receipt_path' => $new], $this->stamp());
        $this->storage->delete($existing['receipt_path'] ?? null);

        return $this->present($this->find($businessId, $id));
    }

    /** A bizonylat fájlja (teljes útvonal + típus) a letöltéshez. @return array{path: string, content_type: string} */
    public function receipt(int $businessId, int $id): array
    {
        $this->authorize($businessId);
        $path = (string) ($this->find($businessId, $id)['receipt_path'] ?? '');
        if ($path === '' || !$this->storage->exists($path)) {
            throw new ApiException(404, '');
        }

        return ['path' => $this->storage->resolve($path), 'content_type' => PrivateStorage::contentType($path)];
    }

    /** @return array<string, mixed> */
    public function deleteReceipt(int $businessId, int $id): array
    {
        $this->authorize($businessId);
        $existing = $this->find($businessId, $id);
        if (($existing['receipt_path'] ?? '') !== '') {
            $this->expenses->update($id, ['receipt_path' => null], $this->stamp());
            $this->storage->delete($existing['receipt_path']);
        }

        return $this->present($this->find($businessId, $id));
    }

    /** Havi bevétel / kiadás összesítő CSV – könyvelőnek átadható. @return array{content: string, file_name: string} */
    public function export(int $businessId): array
    {
        $business = $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'expenses');
        $csv = self::csvRow(['Hónap', 'Bevétel (Ft)', 'Kiadás (Ft)', 'Nettó eredmény (Ft)']);
        $today = $this->clock->now();
        for ($i = self::TREND_MONTHS - 1; $i >= 0; --$i) {
            $start = $today->modify('first day of this month')->modify("-{$i} months");
            $from = $start->format('Y-m-d');
            $to = $start->modify('+1 month')->format('Y-m-d');
            $revenue = $this->expenses->revenueBetween($businessId, $from . ' 00:00:00', $to . ' 00:00:00');
            $spent = $this->expenses->sumBetween($businessId, $from, $to);
            $csv .= self::csvRow([$start->format('Y. m.'), $revenue, $spent, $revenue - $spent]);
        }

        return ['content' => $csv, 'file_name' => 'kalenda-havi-osszesito-' . $business->getSlug() . '-' . $today->format('Y-m-d') . '.csv'];
    }

    /**
     * @param list<mixed> $fields
     */
    public static function csvRow(array $fields): string
    {
        $line = array_map(static function (mixed $f): string {
            $text = (string) $f;

            return preg_match('/[,"\\\\\s]/', $text) === 1 ? '"' . str_replace('"', '""', $text) . '"' : $text;
        }, $fields);

        return implode(',', $line) . "\n";
    }

    /** @param array<string, mixed> $e */
    private static function label(array $e): string
    {
        return 'Kiadás: ' . $e['category'] . ' – ' . number_format((int) $e['amount_huf'], 0, '', ' ') . ' Ft';
    }

    /** @return array<string, mixed> */
    private function values(ExpenseSaveRequest $request): array
    {
        return [
            'category' => $request->category, 'amount_huf' => $request->amountHuf,
            'expense_date' => $request->expenseDate?->format('Y-m-d'), 'vendor' => $request->vendor === '' ? null : $request->vendor,
            'is_recurring' => (int) ($request->isRecurring === true),
        ];
    }

    /** Ismétlődő kiadásnál a következő esedékesség a dátum + 1 hónap (megtartva a már beállítottat). @return array<string, mixed> */
    private function recurrence(int $recurring, string $date, ?string $existingNext): array
    {
        if ($recurring === 0) {
            return ['next_occurrence_at' => null, 'recurrence_interval' => null];
        }

        return [
            'next_occurrence_at' => $existingNext ?? (new \DateTimeImmutable($date))->modify('+1 month')->format('Y-m-d'),
            'recurrence_interval' => 'monthly',
        ];
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        return $this->expenses->find($businessId, $id) ?? throw ApiException::notFound('Nem található.');
    }

    /**
     * @param array<string, mixed> $e
     *
     * @return array<string, mixed>
     */
    private function present(array $e): array
    {
        return [
            'id' => (int) $e['id'], 'category' => $e['category'], 'amount_huf' => (int) $e['amount_huf'], 'expense_date' => $e['expense_date'],
            'vendor' => $e['vendor'], 'is_recurring' => (bool) $e['is_recurring'], 'next_occurrence_at' => $e['next_occurrence_at'],
            'has_receipt' => ($e['receipt_path'] ?? '') !== '',
        ];
    }

    private function date(?string $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (\DateTimeImmutable::createFromFormat('!Y-m-d', $value) === false) {
            throw ApiException::field($field, 'A mező értéke érvénytelen.');
        }

        return $value;
    }

    private function authorize(int $businessId): void
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'expenses');
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
