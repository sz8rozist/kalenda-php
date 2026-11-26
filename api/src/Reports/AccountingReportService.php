<?php

declare(strict_types=1);

namespace App\Reports;

use App\Entity\Business;
use App\Subscription\Plans;
use App\Timesheet\TimesheetService;

/**
 * Mini-ERP: havi pénzügyi összesítő a könyvelőnek. Nem könyvelés és nem bevallás. Az ÁFA-bontás tájékoztató jellegű: a termékek
 * a saját kulcsukkal, minden más a vállalkozás beállított kulcsával számolva. Átmeneti: a termékeladás- és bérlet-bizonylatok
 * (a számlázás következő köre) még nem szerepelnek a bizonylatlistában.
 */
final class AccountingReportService
{
    private const METHODS = ['cash', 'card', 'transfer', 'other'];

    public function __construct(
        private readonly ReportsRepository $repo,
        private readonly Plans $plans,
        private readonly TimesheetService $timesheet,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(Business $business, string $month): array
    {
        $id = (int) $business->getId();
        $startDate = $month . '-01';
        $endDate = (new \DateTimeImmutable($startDate))->modify('last day of this month')->format('Y-m-d');
        $start = $startDate . ' 00:00:00';
        $end = (new \DateTimeImmutable($startDate))->modify('+1 month')->format('Y-m-d') . ' 00:00:00';

        $settings = $this->settings($id);
        $voucherOnRedemption = ($settings['voucher_vat_mode'] ?? '') === 'on_redemption';
        $defaultVat = ($settings['billingo_vat'] ?? '') !== '' ? $settings['billingo_vat'] : 'AAM';

        $serviceRevenue = $this->repo->serviceRevenue($id, $start, $end);
        $passCovered = $this->repo->passCovered($id, $start, $end, $voucherOnRedemption);
        $onlineDeposits = $this->repo->onlineDeposits($id, $start, $end);
        $retained = $this->repo->retainedDeposits($id, $start, $end);

        $productByVat = [];
        foreach ($this->repo->productSalesByVat($id, $start, $end) as $vat => $total) {
            $key = $vat === '' ? $defaultVat : $vat; // a kulcs nélküli termék a vállalkozás alapkulcsával számol
            $productByVat[$key] = ($productByVat[$key] ?? 0) + $total;
        }
        $productSales = array_sum($productByVat);

        $soldByKind = $this->repo->passSoldByKind($id, $start, $end);
        $vouchersSold = $soldByKind['voucher'] ?? 0;
        $passSales = ($soldByKind['pass'] ?? 0) + ($voucherOnRedemption ? 0 : $vouchersSold);

        $registerByMethod = $this->repo->registerIncomeByMethod($id, $start, $end);
        foreach (self::METHODS as $m) {
            $registerByMethod[$m] ??= 0;
        }

        $documents = [];
        foreach ($this->repo->standaloneDocuments($id, $start, $end) as $i) {
            $documents[] = [
                'date' => substr((string) $i['issued_at'], 0, 10), 'number' => $i['number'], 'kind' => $i['kind'], 'role' => 'full', 'source' => 'önálló',
                'customer' => $i['customer_name'], 'amount_huf' => (int) $i['total_huf'], 'payment_method' => $i['payment_method'], 'paid' => $i['paid_at'] !== null,
                'cancelled' => $i['cancelled_at'] !== null, 'cancel_number' => $i['cancel_number'],
            ];
        }
        foreach ($this->repo->appointmentDocuments($id, $start, $end) as $i) {
            $documents[] = [
                'date' => substr((string) $i['created_at'], 0, 10), 'number' => $i['number'], 'kind' => $i['kind'], 'role' => ($i['role'] ?? '') === '' ? 'full' : $i['role'],
                'source' => 'foglalás', 'customer' => $i['customer_name'], 'amount_huf' => (int) $i['amount_huf'], 'payment_method' => $i['payment_method'], 'paid' => true,
                'cancelled' => $i['cancelled_at'] !== null, 'cancel_number' => $i['cancel_number'],
            ];
        }
        usort($documents, static fn (array $a, array $b) => strcmp((string) $a['date'], (string) $b['date']));
        $active = array_filter($documents, static fn (array $d) => !$d['cancelled']);

        $expenses = $this->repo->expensesInRange($id, $startDate, $endDate);
        $byCategory = [];
        foreach ($expenses as $e) {
            $byCategory[$e['category']] = ($byCategory[$e['category']] ?? 0) + (int) $e['amount_huf'];
        }
        arsort($byCategory);
        $expenseTotal = (int) array_sum(array_column($expenses, 'amount_huf'));

        $payrollEstimate = !$business->isSolo() && $this->plans->hasFeature($id, 'timesheet') ? $this->timesheet->estimatedMonthlyPay($id, $startDate) : null;
        $grossRevenue = $serviceRevenue - $passCovered + $retained + $productSales + $passSales;
        $grossByVat = $productByVat;
        $grossByVat[$defaultVat] = ($grossByVat[$defaultVat] ?? 0) + $grossRevenue - $productSales;

        return [
            'month' => $month,
            'business' => ['name' => $business->getName(), 'vat' => $defaultVat],
            'revenue' => [
                'services_huf' => $serviceRevenue, 'services_pass_covered_huf' => $passCovered, 'retained_deposits_huf' => $retained, 'products_huf' => $productSales,
                'passes_sold_huf' => $passSales, 'vouchers_sold_huf' => $vouchersSold, 'voucher_vat_mode' => ($settings['voucher_vat_mode'] ?? '') ?: 'on_sale',
                'gross_total_huf' => $grossRevenue, 'online_deposits_huf' => $onlineDeposits, 'register_by_method' => $registerByMethod,
            ],
            'vat' => $this->vatBreakdown($grossByVat, $defaultVat),
            'documents' => $documents,
            'documents_total_huf' => (int) array_sum(array_column($active, 'amount_huf')),
            'documents_cancelled_count' => count($documents) - count($active),
            'expenses' => array_map(static fn (array $e) => [
                'date' => $e['expense_date'], 'category' => $e['category'], 'vendor' => $e['vendor'], 'amount_huf' => (int) $e['amount_huf'], 'has_receipt' => ($e['receipt_path'] ?? '') !== '',
            ], $expenses),
            'expenses_by_category' => (object) $byCategory,
            'expenses_total_huf' => $expenseTotal,
            'payroll_estimate_huf' => $payrollEstimate,
            'material_cost_huf' => $this->repo->materialCost($id, $start, $end),
            'receivables_at_month_end_huf' => $this->repo->receivablesAt($id, $end),
            'result_huf' => $grossRevenue - $expenseTotal,
        ];
    }

    /** A könyvelőnek átadható ZIP: összesítő + bizonylatlista + kiadások (pontosvesszős CSV, UTF-8 BOM-mal – Excelnek). @param array<string, mixed> $report */
    public function zip(array $report): string
    {
        $r = $report['revenue'];
        $rows = [
            ['Tétel', 'Összeg (Ft)'],
            ['Szolgáltatás-bevétel (megtartott foglalások)', $r['services_huf']],
            ['  ebből bérlettel fedezett', $r['services_pass_covered_huf']],
            ['Megtartott előleg (lemondás / nem jelent meg)', $r['retained_deposits_huf']],
            ['Termékeladás', $r['products_huf']],
            ['Bérlet / utalvány eladás', $r['passes_sold_huf']],
        ];
        if ($r['voucher_vat_mode'] === 'on_redemption') {
            $rows[] = ['Utalvány-eladás (beváltáskor számlázva, nem bevétel)', $r['vouchers_sold_huf']];
        }
        array_push(
            $rows,
            ['Bruttó bevétel összesen', $r['gross_total_huf']], ['Online előleg (Stripe)', $r['online_deposits_huf']],
            ['Pénztár – készpénz', $r['register_by_method']['cash']], ['Pénztár – bankkártya', $r['register_by_method']['card']],
            ['Pénztár – átutalás', $r['register_by_method']['transfer']], ['Pénztár – egyéb', $r['register_by_method']['other']],
            ['ÁFA-kulcs', $report['vat']['code']],
        );
        if (count($report['vat']['lines']) > 1) {
            foreach ($report['vat']['lines'] as $l) {
                $rows[] = ['  ' . $l['code'] . ' – bruttó / nettó / ÁFA', $l['gross_huf'] . ' / ' . $l['net_huf'] . ' / ' . $l['vat_huf']];
            }
        }
        array_push(
            $rows,
            ['Nettó (tájékoztató)', $report['vat']['net_huf']], ['ÁFA (tájékoztató)', $report['vat']['vat_huf']], ['Kiadások összesen', $report['expenses_total_huf']],
            ['Becsült bérköltség (bruttó)', $report['payroll_estimate_huf']], ['Anyagfelhasználás (beszerzési áron)', $report['material_cost_huf']],
            ['Kintlévőség a hónap végén', $report['receivables_at_month_end_huf']], ['Eredmény (bevétel − kiadás)', $report['result_huf']],
        );

        $documents = [['Dátum', 'Sorszám', 'Típus', 'Forrás', 'Vevő', 'Összeg (Ft)', 'Fizetési mód', 'Kifizetve', 'Sztornózva', 'Sztornó sorszáma']];
        foreach ($report['documents'] as $d) {
            $documents[] = [$d['date'], $d['number'], self::documentTypeLabel($d['kind'], $d['role']), $d['source'], $d['customer'], $d['amount_huf'], self::paymentMethodLabel($d['payment_method']), $d['paid'] ? 'igen' : 'nem', $d['cancelled'] ? 'igen' : 'nem', $d['cancel_number']];
        }
        $expenseRows = [['Dátum', 'Kategória', 'Beszállító', 'Összeg (Ft)', 'Bizonylat csatolva']];
        foreach ($report['expenses'] as $e) {
            $expenseRows[] = [$e['date'], $e['category'], $e['vendor'], $e['amount_huf'], $e['has_receipt'] ? 'igen' : 'nem'];
        }

        $zip = new \ZipArchive();
        $path = tempnam(sys_get_temp_dir(), 'acc');
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach (['osszesito.csv' => $rows, 'bizonylatok.csv' => $documents, 'kiadasok.csv' => $expenseRows] as $name => $data) {
            $zip->addFromString($name, "\u{FEFF}" . implode('', array_map(self::csvRow(...), $data)));
        }
        $zip->close();
        $content = (string) file_get_contents($path);
        @unlink($path);

        return $content;
    }

    public static function documentTypeLabel(string $kind, string $role): string
    {
        if ($kind === 'receipt') {
            return 'nyugta';
        }

        return match ($role) {
            'deposit' => 'előlegszámla',
            'final' => 'végszámla',
            default => 'számla',
        };
    }

    public static function paymentMethodLabel(?string $method): string
    {
        return match ($method) {
            'online' => 'online kártya', 'card' => 'bankkártya', 'cash' => 'készpénz', 'transfer' => 'átutalás', 'voucher' => 'utalvány', 'other' => 'egyéb',
            default => '',
        };
    }

    /** ÁFA-kulcs kódja → százalék. */
    public static function vatRate(string $code): int
    {
        return match ($code) {
            '27%' => 27, '18%' => 18, '5%' => 5,
            default => 0,
        };
    }

    /**
     * Bruttó → nettó + ÁFA kulcsonként (tájékoztató).
     *
     * @param array<string, int> $grossByCode
     *
     * @return array<string, mixed>
     */
    private function vatBreakdown(array $grossByCode, string $defaultCode): array
    {
        $lines = [];
        foreach ($grossByCode as $code => $gross) {
            if ($gross === 0) {
                continue;
            }
            $rate = self::vatRate((string) $code);
            $net = $rate > 0 ? (int) round($gross / (1 + $rate / 100)) : $gross;
            $lines[] = ['code' => (string) $code, 'rate' => $rate, 'gross_huf' => $gross, 'net_huf' => $net, 'vat_huf' => $gross - $net];
        }

        return [
            'code' => count($lines) > 1 ? 'vegyes' : ($lines === [] ? $defaultCode : $lines[0]['code']),
            'rate' => count($lines) === 1 ? $lines[0]['rate'] : self::vatRate($defaultCode),
            'net_huf' => (int) array_sum(array_column($lines, 'net_huf')), 'vat_huf' => (int) array_sum(array_column($lines, 'vat_huf')), 'lines' => $lines,
        ];
    }

    /** @return array<string, mixed> */
    private function settings(int $businessId): array
    {
        return $this->repo->businessSettings($businessId);
    }

    /** @param list<mixed> $fields */
    private static function csvRow(array $fields): string
    {
        return implode(';', array_map(static function (mixed $f): string {
            $text = (string) $f;

            return preg_match('/[;"\\\\\s]/', $text) === 1 ? '"' . str_replace('"', '""', $text) . '"' : $text;
        }, $fields)) . "\n";
    }
}
