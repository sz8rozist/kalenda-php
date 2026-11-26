<?php

declare(strict_types=1);

namespace App\Invoicing;

use App\Security\LaravelCrypt;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/** A számlázás táblái: `appointment_invoices`, `standalone_invoices`, a vevő-partner azonosító és a vállalkozás számlázó-kulcsai (SQL csak itt). */
final class InvoicingRepository
{
    public function __construct(private readonly Connection $db, private readonly LaravelCrypt $crypt)
    {
    }

    /** A vállalkozás sora, a számlázó-kulcsok VISSZAFEJTVE (csak szerver-oldali használatra!). @return array<string, mixed>|null */
    public function business(int $businessId): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM businesses WHERE id = ?', [$businessId]);
        if ($row === false) {
            return null;
        }
        foreach (['billingo_api_key', 'szamlazzhu_agent_key'] as $column) {
            if (($row[$column] ?? '') !== '') {
                try {
                    $row[$column] = $this->crypt->decrypt((string) $row[$column]);
                } catch (\Throwable) {
                    $row[$column] = null; // nem olvasható (hiányzó / más APP_KEY) → a számlázás „nincs beállítva”
                }
            }
        }

        return $row;
    }

    // ─── Foglalás-bizonylatok ──────────────────────────────────────────────────

    /** @return list<array<string, mixed>> */
    public function activeForAppointment(int $appointmentId): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM appointment_invoices WHERE appointment_id = ? AND cancelled_at IS NULL ORDER BY id', [$appointmentId]);
    }

    /** @return list<array<string, mixed>> */
    public function allForAppointment(int $appointmentId): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM appointment_invoices WHERE appointment_id = ? ORDER BY id', [$appointmentId]);
    }

    public function activeSum(int $appointmentId): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(SUM(amount_huf), 0) FROM appointment_invoices WHERE appointment_id = ? AND cancelled_at IS NULL', [$appointmentId]);
    }

    public function existsActiveForPayment(int $appointmentId, int $paymentId): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM appointment_invoices WHERE appointment_id = ? AND payment_id = ? AND cancelled_at IS NULL LIMIT 1', [$appointmentId, $paymentId]);
    }

    /** @param array<string, mixed> $values */
    public function insertAppointmentInvoice(array $values, string $stamp): int
    {
        $this->db->insert('appointment_invoices', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findAppointmentInvoice(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM appointment_invoices WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $values */
    public function updateAppointmentInvoice(int $id, array $values, string $stamp): void
    {
        $this->db->update('appointment_invoices', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    // ─── Önálló bizonylatok ────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    public function findStandalone(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM standalone_invoices WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @param array<string, mixed> $values */
    public function insertStandalone(array $values, string $stamp): int
    {
        $this->db->insert('standalone_invoices', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function updateStandalone(int $id, array $values, string $stamp): void
    {
        $this->db->update('standalone_invoices', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public function searchStandalone(int $businessId, ?string $customerLike, ?string $from, ?string $to, ?string $payment, string $today, int $limit, int $offset): array
    {
        $where = 'i.business_id = ?';
        $params = [$businessId];
        if ($customerLike !== null) {
            $where .= ' AND c.name LIKE ?';
            $params[] = $customerLike;
        }
        if ($from !== null) {
            $where .= ' AND i.issued_at >= ?';
            $params[] = $from;
        }
        if ($to !== null) {
            $where .= ' AND i.issued_at < ?';
            $params[] = $to;
        }
        $where .= match ($payment) {
            'paid' => ' AND i.paid_at IS NOT NULL AND i.cancelled_at IS NULL',
            'unpaid' => ' AND i.paid_at IS NULL AND i.cancelled_at IS NULL',
            'overdue' => ' AND i.paid_at IS NULL AND i.cancelled_at IS NULL AND i.due_date < ?',
            default => '',
        };
        if ($payment === 'overdue') {
            $params[] = $today;
        }
        $order = in_array($payment, ['unpaid', 'overdue'], true) ? 'i.due_date ASC, i.issued_at DESC' : 'i.issued_at DESC';
        $from = "FROM standalone_invoices i JOIN customers c ON c.id = i.customer_id WHERE {$where}";

        return [
            'rows' => $this->db->fetchAllAssociative("SELECT i.*, c.name AS customer_name, c.email AS customer_email {$from} ORDER BY {$order}, i.id DESC LIMIT {$limit} OFFSET {$offset}", $params),
            'total' => (int) $this->db->fetchOne("SELECT COUNT(*) {$from}", $params),
        ];
    }

    // ─── Vevő ──────────────────────────────────────────────────────────────────

    public function partnerId(int $businessId, ?int $customerId): ?int
    {
        if ($customerId === null) {
            return null;
        }
        $id = $this->db->fetchOne('SELECT billingo_partner_id FROM business_customers WHERE business_id = ? AND customer_id = ?', [$businessId, $customerId]);

        return $id === false || $id === null ? null : (int) $id;
    }

    public function savePartnerId(int $businessId, int $customerId, int $partnerId, string $stamp): void
    {
        $this->db->executeStatement(
            'INSERT INTO business_customers (business_id, customer_id, billingo_partner_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE billingo_partner_id = VALUES(billingo_partner_id), updated_at = VALUES(updated_at)',
            [$businessId, $customerId, $partnerId, $stamp, $stamp],
        );
    }

    /** @return array<string, mixed>|null */
    public function customer(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM customers WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function profile(int $businessId, int $customerId): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM business_customers WHERE business_id = ? AND customer_id = ?', [$businessId, $customerId]);

        return $row === false ? null : $row;
    }

    public function serviceName(int $serviceId): ?string
    {
        $name = $this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$serviceId]);

        return $name === false ? null : (string) $name;
    }

    /** E-mail alapján meglévő vevő, különben új (e-mail nélkül mindig új). @return array<string, mixed> */
    public function resolveCustomer(string $name, ?string $email, string $stamp): array
    {
        if ($email !== null && $email !== '') {
            $row = $this->db->fetchAssociative('SELECT * FROM customers WHERE email = ? ORDER BY id LIMIT 1', [$email]);
            if ($row !== false) {
                return $row;
            }
        }
        $this->db->insert('customers', ['uuid' => Uuid::v4()->toRfc4122(), 'name' => $name, 'email' => $email === '' ? null : $email, 'created_at' => $stamp, 'updated_at' => $stamp]);

        return $this->customer((int) $this->db->lastInsertId()) ?? [];
    }
}
