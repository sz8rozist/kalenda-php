<?php

declare(strict_types=1);

namespace App\Activity;

use App\Business\BusinessAccess;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;

/** Tevékenységnapló – csak a tulajdonos nézheti meg (csomag: activity_log). */
final class ActivityLogService
{
    /** A napi takarítás (az ütemező fázisában) ennél régebbi bejegyzéseket töröl. */
    public const RETENTION_DAYS = 365;

    public function __construct(
        private readonly Connection $db,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
    ) {
    }

    /**
     * Szűrők: subject_type, actor (user:<id> | owner | staff | customer | system), search (a módosított elem neve), date_from, date_to
     * (napok, a záró nap is benne van).
     *
     * @return array<string, mixed>
     */
    public function list(int $businessId, ?string $subjectType, ?string $actor, ?string $search, ?string $dateFrom, ?string $dateTo, int $page, int $size): array
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'activity_log');
        $size = max(1, min(100, $size));
        $page = max(0, $page);

        $where = 'business_id = ?';
        $params = [$businessId];
        if ($subjectType !== null && $subjectType !== '') {
            $where .= ' AND subject_type = ?';
            $params[] = $subjectType;
        }
        if ($actor !== null && $actor !== '') {
            if (str_starts_with($actor, 'user:')) {
                $where .= ' AND user_id = ?';
                $params[] = (int) substr($actor, 5);
            } else {
                $where .= ' AND actor_type = ?';
                $params[] = $actor;
            }
        }
        if ($search !== null && trim($search) !== '') {
            $where .= ' AND subject_label LIKE ?';
            $params[] = '%' . addcslashes(trim($search), '%_\\') . '%';
        }
        if ($this->day($dateFrom, 'date_from') !== null) {
            $where .= ' AND created_at >= ?';
            $params[] = $dateFrom . ' 00:00:00';
        }
        if ($this->day($dateTo, 'date_to') !== null) {
            $where .= ' AND created_at < ?';
            $params[] = (new \DateTimeImmutable((string) $dateTo))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        }

        $rows = $this->db->fetchAllAssociative('SELECT * FROM activity_logs WHERE ' . $where . ' ORDER BY created_at DESC, id DESC LIMIT ' . $size . ' OFFSET ' . ($page * $size), $params);
        $total = (int) $this->db->fetchOne('SELECT COUNT(*) FROM activity_logs WHERE ' . $where, $params);

        return [
            'entries' => [
                'content' => array_map(static fn (array $l) => [
                    'id' => (int) $l['id'], 'business_id' => (int) $l['business_id'], 'user_id' => $l['user_id'] === null ? null : (int) $l['user_id'],
                    'actor_type' => $l['actor_type'], 'actor_name' => $l['actor_name'], 'action' => $l['action'], 'subject_type' => $l['subject_type'],
                    'subject_id' => $l['subject_id'] === null ? null : (int) $l['subject_id'], 'subject_label' => $l['subject_label'],
                    'changes' => $l['changes'] === null ? null : json_decode((string) $l['changes'], true), 'ip' => $l['ip'],
                    'created_at' => ApiDates::local(new \DateTimeImmutable($l['created_at'])),
                ], $rows),
                'page' => ['size' => $size, 'number' => $page, 'totalElements' => $total, 'totalPages' => (int) ceil($total / $size)],
            ],
            'subject_types' => array_map('strval', $this->db->fetchFirstColumn('SELECT DISTINCT subject_type FROM activity_logs WHERE business_id = ? ORDER BY subject_type', [$businessId])),
            'actors' => array_map(static fn (array $a) => ['user_id' => (int) $a['user_id'], 'actor_name' => $a['actor_name']], $this->db->fetchAllAssociative(
                'SELECT user_id, MAX(actor_name) AS actor_name FROM activity_logs WHERE business_id = ? AND user_id IS NOT NULL GROUP BY user_id ORDER BY actor_name',
                [$businessId],
            )),
            'retention_days' => self::RETENTION_DAYS,
        ];
    }

    private function day(?string $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (\DateTimeImmutable::createFromFormat('!Y-m-d', $value) === false) {
            throw ApiException::field($field, 'A mező értéke érvénytelen.');
        }

        return $value;
    }
}
