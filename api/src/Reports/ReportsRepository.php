<?php

declare(strict_types=1);

namespace App\Reports;

use Doctrine\DBAL\Connection;

/** A pénzügyi riportok összesítő lekérdezései (SQL csak itt). Minden időszak kizáró felső határral (>= from, < to). */
final class ReportsRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed> */
    public function businessSettings(int $businessId): array
    {
        return $this->db->fetchAssociative('SELECT billingo_vat, voucher_vat_mode FROM businesses WHERE id = ?', [$businessId]) ?: [];
    }

    /** Szolgáltatás-bevétel: a bevételnek számító státuszú foglalások teljes ára. */
    public function serviceRevenue(int $businessId, string $from, string $to): int
    {
        return (int) $this->db->fetchOne("SELECT COALESCE(SUM(total_price_huf), 0) FROM appointments WHERE business_id = ? AND status IN ('completed', 'confirmed') AND starts_at >= ? AND starts_at < ?", [$businessId, $from, $to]);
    }

    /** A helyszínen / online befolyt szolgáltatás-bevétel (a bérlettel fedezett alapár a bérlet eladásakor folyt be). */
    public function collectedServiceIncome(int $businessId, string $from, string $to): int
    {
        return (int) $this->db->fetchOne(
            "SELECT COALESCE(SUM(CASE WHEN customer_pass_id IS NULL THEN COALESCE(total_price_huf, 0) ELSE addons_price_huf END), 0)
             FROM appointments WHERE business_id = ? AND status IN ('completed', 'confirmed') AND starts_at >= ? AND starts_at < ?",
            [$businessId, $from, $to],
        );
    }

    /** A bérlettel (és az eladáskor számlázott utalvánnyal) fedezett alapár; $onlyPassKind: a beváltáskor számlázott utalvány nem számít. */
    public function passCovered(int $businessId, string $from, string $to, bool $onlyPassKind): int
    {
        return (int) $this->db->fetchOne(
            "SELECT COALESCE(SUM(a.total_price_huf - a.addons_price_huf), 0) FROM appointments a
             WHERE a.business_id = ? AND a.status IN ('completed', 'confirmed') AND a.starts_at >= ? AND a.starts_at < ? AND a.customer_pass_id IS NOT NULL
               AND (? = 0 OR EXISTS (SELECT 1 FROM customer_passes p JOIN pass_types t ON t.id = p.pass_type_id WHERE p.id = a.customer_pass_id AND t.kind = 'pass'))",
            [$businessId, $from, $to, (int) $onlyPassKind],
        );
    }

    public function onlineDeposits(int $businessId, string $from, string $to): int
    {
        return (int) $this->db->fetchOne("SELECT COALESCE(SUM(payment_amount_huf), 0) FROM appointments WHERE business_id = ? AND payment_status = 'paid' AND paid_at >= ? AND paid_at < ?", [$businessId, $from, $to]);
    }

    /** Megtartott előleg: lemondott / nem megjelent foglalás kifizetett előlege. */
    public function retainedDeposits(int $businessId, string $from, string $to): int
    {
        return (int) $this->db->fetchOne("SELECT COALESCE(SUM(payment_amount_huf), 0) FROM appointments WHERE business_id = ? AND status IN ('cancelled', 'no_show') AND payment_status = 'paid' AND starts_at >= ? AND starts_at < ?", [$businessId, $from, $to]);
    }

    /** Az időszakban eladott (kifizetett) bérletek / utalványok ára típusonként. @return array<string, int> */
    public function passSoldByKind(int $businessId, string $from, string $to): array
    {
        $map = [];
        foreach ($this->db->fetchAllAssociative(
            "SELECT t.kind, SUM(t.price_huf) AS total FROM customer_passes p JOIN pass_types t ON t.id = p.pass_type_id
             WHERE p.business_id = ? AND p.payment_status = 'paid' AND p.created_at >= ? AND p.created_at < ? GROUP BY t.kind",
            [$businessId, $from, $to],
        ) as $r) {
            $map[(string) $r['kind']] = (int) $r['total'];
        }

        return $map;
    }

    public function passSoldTotal(int $businessId, string $from, string $to): int
    {
        return array_sum($this->passSoldByKind($businessId, $from, $to));
    }

    /** A termékeladás összege ÁFA-kulcsonként (a kulcs nélküli null kulccsal). @return array<string, int> */
    public function productSalesByVat(int $businessId, string $from, string $to): array
    {
        $map = [];
        foreach ($this->db->fetchAllAssociative(
            'SELECT p.vat AS vat, SUM(s.total_huf) AS total FROM product_sales s JOIN products p ON p.id = s.product_id
             WHERE s.business_id = ? AND s.sold_at >= ? AND s.sold_at < ? GROUP BY p.vat',
            [$businessId, $from, $to],
        ) as $r) {
            $map[(string) ($r['vat'] ?? '')] = (int) $r['total'];
        }

        return $map;
    }

    /** Pénztári bevétel fizetési módonként. @return array<string, int> */
    public function registerIncomeByMethod(int $businessId, string $from, string $to): array
    {
        $map = [];
        foreach ($this->db->fetchAllAssociative("SELECT method, SUM(amount_huf) AS total FROM payments WHERE business_id = ? AND kind = 'income' AND paid_at >= ? AND paid_at < ? GROUP BY method ORDER BY method", [$businessId, $from, $to]) as $r) {
            $map[(string) $r['method']] = (int) $r['total'];
        }

        return $map;
    }

    /** Az anyagfelhasználás beszerzési áron. */
    public function materialCost(int $businessId, string $from, string $to): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(SUM(cost_huf), 0) FROM material_consumptions WHERE business_id = ? AND consumed_at >= ? AND consumed_at < ?', [$businessId, $from, $to]);
    }

    /** A kintlévőség egy időpontban: kiállítva, nem sztornózva, és akkor még nem fizetett. */
    public function receivablesAt(int $businessId, string $at): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(SUM(total_huf), 0) FROM standalone_invoices WHERE business_id = ? AND cancelled_at IS NULL AND issued_at < ? AND (paid_at IS NULL OR paid_at >= ?)', [$businessId, $at, $at]);
    }

    /** Esedékes nyitott számlák összege az időszakban; $includeOverdue: a lejártakat és a határidő nélkülieket is. */
    public function receivablesDue(int $businessId, string $start, string $end, bool $includeOverdue): int
    {
        return (int) $this->db->fetchOne(
            'SELECT COALESCE(SUM(total_huf), 0) FROM standalone_invoices WHERE business_id = ? AND paid_at IS NULL AND cancelled_at IS NULL
               AND ((due_date >= ? AND due_date <= ?) OR (? = 1 AND (due_date < ? OR due_date IS NULL)))',
            [$businessId, $start, $end, (int) $includeOverdue, $start],
        );
    }

    // ─── Kiadások ──────────────────────────────────────────────────────────────

    /** @return list<array<string, mixed>> */
    public function expensesInRange(int $businessId, string $from, string $to): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM expenses WHERE business_id = ? AND expense_date >= ? AND expense_date <= ? ORDER BY expense_date, id', [$businessId, $from, $to]);
    }

    /** @return list<array<string, mixed>> */
    public function recurringExpenses(int $businessId): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM expenses WHERE business_id = ? AND is_recurring = 1 AND next_occurrence_at IS NOT NULL', [$businessId]);
    }

    /** Az „egyéb” kiadások összege (nem ismétlődő, nem bér) – a cash-flow múltbeli átlagához. */
    public function otherExpenses(int $businessId, string $from, string $to): int
    {
        return (int) $this->db->fetchOne("SELECT COALESCE(SUM(amount_huf), 0) FROM expenses WHERE business_id = ? AND expense_date >= ? AND expense_date <= ? AND recurrence_interval IS NULL AND category <> 'bér'", [$businessId, $from, $to]);
    }

    /** A beszerzési rendelésekből könyvelt (nem ismétlődő, nem bér) kiadások összege. */
    public function purchaseLinkedExpenses(int $businessId, string $from, string $to): int
    {
        return (int) $this->db->fetchOne(
            "SELECT COALESCE(SUM(e.amount_huf), 0) FROM expenses e
             WHERE e.business_id = ? AND e.expense_date >= ? AND e.expense_date <= ? AND e.recurrence_interval IS NULL AND e.category <> 'bér'
               AND EXISTS (SELECT 1 FROM purchase_orders o WHERE o.business_id = ? AND o.expense_id = e.id)",
            [$businessId, $from, $to, $businessId],
        );
    }

    /** Leadott (még meg nem érkezett) beszerzések összege az időszakban. */
    public function openPurchases(int $businessId, string $start, string $end, bool $includeUndated): int
    {
        return (int) $this->db->fetchOne(
            "SELECT COALESCE(SUM(total_huf), 0) FROM purchase_orders WHERE business_id = ? AND status = 'ordered'
               AND ((expected_date >= ? AND expected_date <= ?) OR (? = 1 AND (expected_date IS NULL OR expected_date < ?)))",
            [$businessId, $start, $end, (int) $includeUndated, $start],
        );
    }

    // ─── Foglalások a cash-flow-hoz ────────────────────────────────────────────

    /** Lefoglalt, még élő időpontok. @return list<array<string, mixed>> */
    public function liveAppointments(int $businessId, string $from, string $to): array
    {
        return $this->db->fetchAllAssociative("SELECT * FROM appointments WHERE business_id = ? AND status IN ('pending', 'confirmed') AND starts_at >= ? AND starts_at < ?", [$businessId, $from, $to]);
    }

    /** Megjelenési arányhoz: a lezárt foglalások száma státuszonként. @return array<string, int> */
    public function closedByStatus(int $businessId, string $since, string $until): array
    {
        $map = [];
        foreach ($this->db->fetchAllAssociative("SELECT status, COUNT(*) AS total FROM appointments WHERE business_id = ? AND starts_at >= ? AND starts_at <= ? AND status IN ('completed', 'no_show', 'cancelled') GROUP BY status", [$businessId, $since, $until]) as $r) {
            $map[(string) $r['status']] = (int) $r['total'];
        }

        return $map;
    }

    // ─── Bizonylatok a könyvelői riporthoz ─────────────────────────────────────

    /** @return list<array<string, mixed>> */
    public function standaloneDocuments(int $businessId, string $from, string $to): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT i.*, c.name AS customer_name FROM standalone_invoices i LEFT JOIN customers c ON c.id = i.customer_id WHERE i.business_id = ? AND i.issued_at >= ? AND i.issued_at < ?',
            [$businessId, $from, $to],
        );
    }

    /** @return list<array<string, mixed>> */
    public function appointmentDocuments(int $businessId, string $from, string $to): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT i.*, c.name AS customer_name FROM appointment_invoices i JOIN appointments a ON a.id = i.appointment_id AND a.business_id = ?
             LEFT JOIN customers c ON c.id = a.customer_id WHERE i.created_at >= ? AND i.created_at < ?',
            [$businessId, $from, $to],
        );
    }
}
