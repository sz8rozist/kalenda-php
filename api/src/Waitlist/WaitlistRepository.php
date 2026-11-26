<?php

declare(strict_types=1);

namespace App\Waitlist;

use Doctrine\DBAL\Connection;

/** A `waitlist` tábla (SQL csak itt). */
final class WaitlistRepository
{
    private const TOKEN_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM waitlist WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM waitlist WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function findByToken(string $token): ?array
    {
        $row = $token === '' ? false : $this->db->fetchAssociative('SELECT * FROM waitlist WHERE token = ?', [$token]);

        return $row === false ? null : $row;
    }

    /** Aktív (várakozó / értesített) bejegyzés ugyanazzal az e-mail címmel erre a szolgáltatásra. @return list<array<string, mixed>> */
    public function findActive(int $businessId, int $serviceId, string $email): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT * FROM waitlist WHERE business_id = ? AND service_id = ? AND customer_email = ? AND status IN ('waiting', 'notified')",
            [$businessId, $serviceId, $email],
        );
    }

    /**
     * A sor következő várakozója: a legrégebb óta várakozó, a szakember- és napi preferenciát tiszteletben tartva.
     *
     * @return array<string, mixed>|null
     */
    public function findNextWaiting(int $businessId, int $serviceId, ?int $staffId, string $day): ?array
    {
        $row = $this->db->fetchAssociative(
            "SELECT * FROM waitlist WHERE business_id = ? AND service_id = ? AND status = 'waiting'
               AND (staff_id IS NULL OR staff_id = ?) AND (preferred_date IS NULL OR preferred_date = ?)
             ORDER BY created_at ASC, id ASC LIMIT 1",
            [$businessId, $serviceId, $staffId, $day],
        );

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public function staleOffers(string $now): array
    {
        return $this->db->fetchAllAssociative("SELECT * FROM waitlist WHERE status = 'notified' AND offer_expires_at < ?", [$now]);
    }

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public function search(int $businessId, ?string $status, ?int $serviceId, int $limit, int $offset): array
    {
        $where = ['business_id = ?'];
        $params = [$businessId];
        if ($status !== null) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        if ($serviceId !== null) {
            $where[] = 'service_id = ?';
            $params[] = $serviceId;
        }
        $clause = implode(' AND ', $where);

        return [
            'rows' => $this->db->fetchAllAssociative("SELECT * FROM waitlist WHERE {$clause} ORDER BY created_at DESC, id DESC LIMIT {$limit} OFFSET {$offset}", $params),
            'total' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM waitlist WHERE {$clause}", $params),
        ];
    }

    /** @return array{waiting: int, notified: int, booked: int, expired: int} */
    public function counts(int $businessId): array
    {
        $counts = ['waiting' => 0, 'notified' => 0, 'booked' => 0, 'expired' => 0];
        foreach ($this->db->fetchAllAssociative('SELECT status, COUNT(*) AS total FROM waitlist WHERE business_id = ? GROUP BY status', [$businessId]) as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }

        return $counts;
    }

    /** @param array<string, mixed> $values */
    public function insert(int $businessId, array $values, string $stamp): int
    {
        $this->db->insert('waitlist', $values + ['business_id' => $businessId, 'token' => self::token(48), 'status' => 'waiting', 'created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function update(int $id, array $values, string $stamp): void
    {
        $this->db->update('waitlist', $values + ['updated_at' => $stamp], ['id' => $id]);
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
