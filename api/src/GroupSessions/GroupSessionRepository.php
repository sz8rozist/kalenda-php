<?php

declare(strict_types=1);

namespace App\GroupSessions;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/** A `group_sessions` tábla és a jelentkezések (appointments.group_session_id) lekérdezései (SQL csak itt). */
final class GroupSessionRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM group_sessions WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** Az alkalom sora zárolva (a jelentkezésekkel versenyző módosításhoz) – tranzakcióban hívandó. @return array<string, mixed>|null */
    public function findForUpdate(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM group_sessions WHERE id = ? FOR UPDATE', [$id]);

        return $row === false ? null : $row;
    }

    /** A vállalkozói lista: időszak + opcionális státusz, kezdés szerint növekvően. @return array{rows: list<array<string, mixed>>, total: int} */
    public function search(int $businessId, string $from, string $to, ?string $status, int $limit, int $offset): array
    {
        $where = 'business_id = ? AND starts_at >= ? AND starts_at < ?';
        $params = [$businessId, $from, $to];
        if ($status !== null) {
            $where .= ' AND status = ?';
            $params[] = $status;
        }

        return [
            'rows' => $this->db->fetchAllAssociative("SELECT * FROM group_sessions WHERE {$where} ORDER BY starts_at, id LIMIT {$limit} OFFSET {$offset}", $params),
            'total' => (int) $this->db->fetchOne("SELECT COUNT(*) FROM group_sessions WHERE {$where}", $params),
        ];
    }

    /** A nyilvános lista: a közelgő, nem lemondott alkalmak. @return list<array<string, mixed>> */
    public function upcoming(int $businessId, string $from, string $to): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT * FROM group_sessions WHERE business_id = ? AND status = 'scheduled' AND starts_at >= ? AND starts_at < ? ORDER BY starts_at, id",
            [$businessId, $from, $to],
        );
    }

    /** Van-e az oktatónak másik (nem lemondott) alkalma, ami átfed az időszakkal. */
    public function existsOverlap(int $staffId, string $from, string $to, ?int $excludeId): bool
    {
        return $this->db->fetchOne(
            "SELECT 1 FROM group_sessions WHERE staff_id = ? AND status = 'scheduled' AND starts_at < ? AND ends_at > ? AND (? IS NULL OR id <> ?) LIMIT 1",
            [$staffId, $to, $from, $excludeId, $excludeId],
        ) !== false;
    }

    /** @param array<string, mixed> $values */
    public function insert(int $businessId, array $values, string $stamp): int
    {
        $this->db->insert('group_sessions', $values + ['uuid' => Uuid::v4()->toRfc4122(), 'business_id' => $businessId, 'status' => 'scheduled', 'created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function update(int $id, array $values, string $stamp): void
    {
        $this->db->update('group_sessions', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    /** A foglalt helyek (fizetésre váró + megerősített jelentkezések) száma. */
    public function countActive(int $sessionId): int
    {
        return (int) $this->db->fetchOne("SELECT COUNT(*) FROM appointments WHERE group_session_id = ? AND status IN ('pending', 'confirmed')", [$sessionId]);
    }

    /** @param list<int> $ids @return array<int, int> */
    public function activeCounts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $map = [];
        foreach ($this->db->fetchAllAssociative(
            "SELECT group_session_id, COUNT(*) AS total FROM appointments WHERE group_session_id IN (?) AND status IN ('pending', 'confirmed') GROUP BY group_session_id",
            [$ids],
            [ArrayParameterType::INTEGER],
        ) as $row) {
            $map[(int) $row['group_session_id']] = (int) $row['total'];
        }

        return $map;
    }

    public function hasActiveAttendee(int $sessionId, int $customerId): bool
    {
        return $this->db->fetchOne("SELECT 1 FROM appointments WHERE group_session_id = ? AND customer_id = ? AND status IN ('pending', 'confirmed') LIMIT 1", [$sessionId, $customerId]) !== false;
    }

    /** @return list<array<string, mixed>> */
    public function activeAttendees(int $sessionId): array
    {
        return $this->db->fetchAllAssociative("SELECT * FROM appointments WHERE group_session_id = ? AND status IN ('pending', 'confirmed') ORDER BY id", [$sessionId]);
    }

    /** @return list<array<string, mixed>> */
    public function attendees(int $sessionId): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM appointments WHERE group_session_id = ? ORDER BY id', [$sessionId]);
    }
}
