<?php

declare(strict_types=1);

namespace App\Booking;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/** Az `appointments`, `appointment_addons` és az ügyfél-keresés lekérdezései (SQL csak itt). */
final class AppointmentRepository
{
    private const TOKEN_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /**
     * A táblázatos lista szűrőkkel (a null szűrők kimaradnak), legújabb kezdés elöl.
     *
     * @param array{status: ?string, staff_id: ?int, service_id: ?int, from: ?string, to_exclusive: ?string, term: ?string} $filter
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function search(int $businessId, array $filter, int $limit, int $offset): array
    {
        $where = ['a.business_id = ?'];
        $params = [$businessId];
        foreach (['status' => 'a.status = ?', 'staff_id' => 'a.staff_id = ?', 'service_id' => 'a.service_id = ?', 'from' => 'a.starts_at >= ?', 'to_exclusive' => 'a.starts_at < ?'] as $key => $sql) {
            if ($filter[$key] !== null) {
                $where[] = $sql;
                $params[] = $filter[$key];
            }
        }
        if ($filter['term'] !== null) {
            $where[] = 'EXISTS (SELECT 1 FROM customers c WHERE c.id = a.customer_id AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?))';
            array_push($params, $filter['term'], $filter['term'], $filter['term']);
        }
        $clause = implode(' AND ', $where);

        return [
            'rows' => $this->db->fetchAllAssociative("SELECT a.* FROM appointments a WHERE {$clause} ORDER BY a.starts_at DESC, a.id DESC LIMIT {$limit} OFFSET {$offset}", $params),
            'total' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM appointments a WHERE {$clause}", $params),
        ];
    }

    /** A naptár-rács foglalás-sorai az időtartományban. @return list<array<string, mixed>> */
    public function calendarRows(int $businessId, string $from, string $to): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT a.id, c.name AS customer_name, s.name AS service_name, s.color, a.starts_at, a.ends_at, a.status, a.payment_status, a.payment_amount_huf, a.service_id, a.staff_id
             FROM appointments a JOIN services s ON s.id = a.service_id LEFT JOIN customers c ON c.id = a.customer_id
             WHERE a.business_id = ? AND a.starts_at >= ? AND a.starts_at <= ? ORDER BY a.starts_at',
            [$businessId, $from, $to],
        );
    }

    /** A munkatárs élő (függő / megerősített) foglalásai a megadott időponttól, időrendben. @return list<array<string, mixed>> */
    public function liveFromForStaff(int $staffId, string $from, int $limit): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT * FROM appointments WHERE staff_id = ? AND status IN ('pending', 'confirmed') AND starts_at >= ? ORDER BY starts_at LIMIT {$limit}",
            [$staffId, $from],
        );
    }

    public function countLiveForStaff(int $staffId, string $from, string $toExclusive): int
    {
        return (int) $this->db->fetchOne(
            "SELECT COUNT(*) FROM appointments WHERE staff_id = ? AND status IN ('pending', 'confirmed') AND starts_at >= ? AND starts_at < ?",
            [$staffId, $from, $toExclusive],
        );
    }

    /** A munkatárs összes foglalása az időtartományban (portál-naptár). @return list<array<string, mixed>> */
    public function inRangeForStaff(int $staffId, string $from, string $to): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM appointments WHERE staff_id = ? AND starts_at >= ? AND starts_at <= ? ORDER BY starts_at', [$staffId, $from, $to]);
    }

    /** @param array<string, mixed> $values */
    public function insert(int $businessId, array $values, string $stamp): int
    {
        $this->db->insert('appointments', $values + [
            'uuid' => Uuid::v4()->toRfc4122(),
            'business_id' => $businessId,
            'cancel_token' => self::token(32),
            'confirmation_token' => self::token(32),
            'manage_token' => self::token(40),
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function update(int $id, array $values, string $stamp): void
    {
        $this->db->update('appointments', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    public function sumAddonMinutes(int $appointmentId): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(SUM(duration_minutes), 0) FROM appointment_addons WHERE appointment_id = ?', [$appointmentId]);
    }

    /** @param list<int> $appointmentIds @return array<int, list<array<string, mixed>>> */
    public function addonsFor(array $appointmentIds): array
    {
        if ($appointmentIds === []) {
            return [];
        }
        $map = [];
        foreach ($this->db->fetchAllAssociative('SELECT * FROM appointment_addons WHERE appointment_id IN (?) ORDER BY id', [$appointmentIds], [ArrayParameterType::INTEGER]) as $row) {
            $map[(int) $row['appointment_id']][] = $row;
        }

        return $map;
    }

    /** Befizetések a foglaláshoz (a pénztárból). @return list<array<string, mixed>> */
    public function incomePayments(int $appointmentId): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT * FROM payments WHERE appointment_id = ? AND kind = 'income' ORDER BY paid_at, id",
            [$appointmentId],
        );
    }

    /** A foglalás felviteléhez választható meglévő ügyfelek: akiknek már volt foglalása. @return list<array<string, mixed>> */
    public function customersOfBusiness(int $businessId): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT c.* FROM customers c WHERE EXISTS (SELECT 1 FROM appointments a WHERE a.customer_id = c.id AND a.business_id = ?) ORDER BY c.name',
            [$businessId],
        );
    }

    public function customerHasAppointment(int $businessId, int $customerId): bool
    {
        return $this->db->fetchOne('SELECT 1 FROM appointments WHERE business_id = ? AND customer_id = ? LIMIT 1', [$businessId, $customerId]) !== false;
    }

    /** @return array<string, mixed>|null */
    public function customer(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM customers WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** Customer::firstOrCreate(['email' => …], ['name' => …, 'phone' => …]). @return array<string, mixed> */
    public function firstOrCreateCustomer(string $email, string $name, ?string $phone, string $stamp): array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM customers WHERE email = ? ORDER BY id LIMIT 1', [$email]);
        if ($row !== false) {
            return $row;
        }
        $this->db->insert('customers', [
            'uuid' => Uuid::v4()->toRfc4122(), 'name' => $name, 'email' => $email, 'phone' => $phone, 'created_at' => $stamp, 'updated_at' => $stamp,
        ]);

        return $this->customer((int) $this->db->lastInsertId()) ?? [];
    }

    /** A munkatárs sorának zárolása (két egyidejű foglalás ne foglalhassa le ugyanazt az idősávot) – tranzakcióban hívandó. */
    public function lockStaff(int $staffId): void
    {
        $this->db->fetchOne('SELECT id FROM staff WHERE id = ? FOR UPDATE', [$staffId]);
    }

    private static function token(int $length): string
    {
        $text = '';
        for ($i = 0; $i < $length; ++$i) {
            $text .= self::TOKEN_ALPHABET[random_int(0, strlen(self::TOKEN_ALPHABET) - 1)];
        }

        return $text;
    }
}
