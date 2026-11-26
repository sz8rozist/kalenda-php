<?php

declare(strict_types=1);

namespace App\Admin;

use App\Dto\Request\AdminFeedbackUpdateRequest;
use App\Feedback\FeedbackService;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Security\CurrentUser;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** Platform-admin (is_admin): statisztika, vállalkozások, foglalások, bejelentések. A jogosultságot minden hívás ellenőrzi. */
final class AdminService
{
    public function __construct(
        private readonly Connection $db,
        private readonly CurrentUser $currentUser,
        private readonly Plans $plans,
        private readonly FeedbackService $feedback,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, int> */
    public function dashboard(): array
    {
        $this->requireAdmin();
        $today = $this->clock->now()->format('Y-m-d');
        $month = $this->clock->now()->format('Y-m-01');
        $count = fn (string $sql, array $params = []): int => (int) $this->db->fetchOne($sql, $params);
        $nextDay = (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
        $nextMonth = (new \DateTimeImmutable($month))->modify('+1 month')->format('Y-m-d');

        return [
            'total_users' => $count('SELECT COUNT(*) FROM users'),
            'total_businesses' => $count('SELECT COUNT(*) FROM businesses'),
            'total_appointments' => $count('SELECT COUNT(*) FROM appointments'),
            'active_subscriptions' => $count("SELECT COUNT(*) FROM subscriptions WHERE status = 'active' AND plan <> 'free'"),
            'free_plan' => $count("SELECT COUNT(*) FROM subscriptions WHERE plan = 'trial'"),
            'basic_plan' => $count("SELECT COUNT(*) FROM subscriptions WHERE plan = 'basic'"),
            'professional_plan' => $count("SELECT COUNT(*) FROM subscriptions WHERE plan = 'professional'"),
            'appointments_today' => $count('SELECT COUNT(*) FROM appointments WHERE starts_at >= ? AND starts_at < ?', [$today, $nextDay]),
            'appointments_this_month' => $count('SELECT COUNT(*) FROM appointments WHERE created_at >= ? AND created_at < ?', [$month, $nextMonth]),
        ];
    }

    /** @return array{content: list<array<string, mixed>>, page: array<string, int>} */
    public function businesses(?string $search, ?string $plan, int $page, int $size): array
    {
        $this->requireAdmin();
        [$page, $size] = $this->paging($page, $size);
        $where = [];
        $params = [];
        if ($search !== null && trim($search) !== '') {
            $like = '%' . addcslashes(trim($search), '\\%_') . '%';
            $where[] = '(b.name LIKE ? OR b.email LIKE ?)';
            array_push($params, $like, $like);
        }
        if ($plan !== null && $plan !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM subscriptions s WHERE s.business_id = b.id AND s.plan = ?)';
            $params[] = $plan;
        }
        $clause = $where === [] ? '1 = 1' : implode(' AND ', $where);
        $total = (int) $this->db->fetchOne("SELECT COUNT(*) FROM businesses b WHERE {$clause}", $params);
        $rows = $this->db->fetchAllAssociative(
            "SELECT b.*, u.name AS owner_name, u.email AS owner_email,
                    (SELECT COUNT(*) FROM appointments WHERE business_id = b.id) AS appointments_count,
                    (SELECT COUNT(*) FROM staff WHERE business_id = b.id) AS staff_count,
                    (SELECT COUNT(*) FROM services WHERE business_id = b.id) AS services_count
             FROM businesses b LEFT JOIN users u ON u.id = b.user_id WHERE {$clause}
             ORDER BY b.created_at DESC, b.id DESC LIMIT {$size} OFFSET " . ($page * $size),
            $params,
        );

        return [
            'content' => array_map(fn (array $b) => [
                'id' => (int) $b['id'], 'name' => $b['name'], 'slug' => $b['slug'], 'email' => $b['email'], 'city' => $b['city'], 'is_active' => (bool) $b['is_active'],
                'owner' => $b['user_id'] === null ? null : ['id' => (int) $b['user_id'], 'name' => $b['owner_name'], 'email' => $b['owner_email']],
                'plan' => $this->plans->planKey((int) $b['id']),
                'appointments_count' => (int) $b['appointments_count'], 'staff_count' => (int) $b['staff_count'], 'services_count' => (int) $b['services_count'],
                'created_at' => self::utc($b['created_at']),
            ], $rows),
            'page' => $this->pageInfo($size, $page, $total),
        ];
    }

    /** Vállalkozás felfüggesztése / visszakapcsolása (a foglalási oldala ettől 404). @return array{is_active: bool} */
    public function toggle(int $businessId): array
    {
        $this->requireAdmin();
        $active = $this->db->fetchOne('SELECT is_active FROM businesses WHERE id = ?', [$businessId]);
        if ($active === false) {
            throw ApiException::notFound(sprintf('No query results for model [App\\Models\\Business] %d', $businessId));
        }
        $new = !(bool) $active;
        $this->db->update('businesses', ['is_active' => (int) $new, 'updated_at' => $this->clock->now()->format('Y-m-d H:i:s')], ['id' => $businessId]);

        return ['is_active' => $new];
    }

    /** @return array{content: list<array<string, mixed>>, page: array<string, int>} */
    public function appointments(?string $status, ?\DateTimeImmutable $date, int $page, int $size): array
    {
        $this->requireAdmin();
        [$page, $size] = $this->paging($page, $size, 30);
        $where = [];
        $params = [];
        if ($status !== null && $status !== '') {
            $where[] = 'a.status = ?';
            $params[] = $status;
        }
        if ($date !== null) {
            $where[] = 'a.starts_at >= ? AND a.starts_at < ?';
            array_push($params, $date->format('Y-m-d 00:00:00'), $date->modify('+1 day')->format('Y-m-d 00:00:00'));
        }
        $clause = $where === [] ? '1 = 1' : implode(' AND ', $where);
        $total = (int) $this->db->fetchOne("SELECT COUNT(*) FROM appointments a WHERE {$clause}", $params);
        $rows = $this->db->fetchAllAssociative(
            "SELECT a.id, a.starts_at, a.status, a.total_price_huf, b.id AS business_id, b.name AS business_name, c.name AS customer, s.name AS service, st.name AS staff
             FROM appointments a LEFT JOIN businesses b ON b.id = a.business_id LEFT JOIN customers c ON c.id = a.customer_id
             LEFT JOIN services s ON s.id = a.service_id LEFT JOIN staff st ON st.id = a.staff_id WHERE {$clause}
             ORDER BY a.starts_at DESC, a.id DESC LIMIT {$size} OFFSET " . ($page * $size),
            $params,
        );

        return [
            'content' => array_map(static fn (array $a) => [
                'id' => (int) $a['id'], 'starts_at' => ApiDates::local(new \DateTimeImmutable($a['starts_at'])), 'status' => $a['status'],
                'business' => $a['business_id'] === null ? null : ['id' => (int) $a['business_id'], 'name' => $a['business_name']],
                'customer' => $a['customer'], 'service' => $a['service'], 'staff' => $a['staff'],
                'total_price_huf' => $a['total_price_huf'] === null ? null : (int) $a['total_price_huf'],
            ], $rows),
            'page' => $this->pageInfo($size, $page, $total),
        ];
    }

    /** @return array{content: list<array<string, mixed>>, page: array<string, int>} */
    public function feedback(?string $status, ?string $type, int $page, int $size): array
    {
        $this->requireAdmin();
        [$page, $size] = $this->paging($page, $size);
        $where = [];
        $params = [];
        foreach (['status' => $status, 'type' => $type] as $column => $value) {
            if ($value !== null && $value !== '') {
                $where[] = "{$column} = ?";
                $params[] = $value;
            }
        }
        $clause = $where === [] ? '1 = 1' : implode(' AND ', $where);
        $total = (int) $this->db->fetchOne("SELECT COUNT(*) FROM feedback_reports WHERE {$clause}", $params);
        $rows = $this->db->fetchAllAssociative("SELECT * FROM feedback_reports WHERE {$clause} ORDER BY created_at DESC, id DESC LIMIT {$size} OFFSET " . ($page * $size), $params);

        return ['content' => $this->presentFeedback($rows), 'page' => $this->pageInfo($size, $page, $total)];
    }

    /** @param list<string> $present @return array<string, mixed> */
    public function updateFeedback(int $id, AdminFeedbackUpdateRequest $request, array $present): array
    {
        $this->requireAdmin();
        if ($this->db->fetchOne('SELECT 1 FROM feedback_reports WHERE id = ?', [$id]) === false) {
            throw ApiException::notFound(sprintf('No query results for model [App\\Models\\FeedbackReport] %d', $id));
        }
        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $values = ['status' => $request->status, 'responded_at' => $stamp, 'updated_at' => $stamp];
        if (in_array('admin_response', $present, true)) {
            $values['admin_response'] = $request->adminResponse === '' ? null : $request->adminResponse;
        }
        $this->db->update('feedback_reports', $values, ['id' => $id]);

        return $this->presentFeedback([$this->db->fetchAssociative('SELECT * FROM feedback_reports WHERE id = ?', [$id])])[0];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function presentFeedback(array $rows): array
    {
        $users = $this->byId('users', array_column($rows, 'user_id'));
        $businesses = $this->byId('businesses', array_filter(array_column($rows, 'business_id'), static fn ($v) => $v !== null));

        return array_map(function (array $r) use ($users, $businesses): array {
            $u = $users[(int) $r['user_id']] ?? null;
            $b = $r['business_id'] === null ? null : ($businesses[(int) $r['business_id']] ?? null);

            return $this->feedback->present($r) + [
                'user' => $u === null ? null : ['id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email']],
                'business' => $b === null ? null : ['id' => (int) $b['id'], 'name' => $b['name']],
            ];
        }, $rows);
    }

    /**
     * @param list<mixed> $ids
     *
     * @return array<int, array<string, mixed>>
     */
    private function byId(string $table, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $map = [];
        foreach ($this->db->fetchAllAssociative("SELECT * FROM {$table} WHERE id IN (?)", [$ids], [\Doctrine\DBAL\ArrayParameterType::INTEGER]) as $row) {
            $map[(int) $row['id']] = $row;
        }

        return $map;
    }

    /** @return array{0: int, 1: int} */
    private function paging(int $page, int $size, int $default = 20): array
    {
        return [max(0, $page), max(1, min(100, $size > 0 ? $size : $default))];
    }

    /** @return array<string, int> */
    private function pageInfo(int $size, int $page, int $total): array
    {
        return ['size' => $size, 'number' => $page, 'totalElements' => $total, 'totalPages' => (int) ceil($total / $size)];
    }

    private static function utc(mixed $value): ?string
    {
        return $value === null ? null : ApiDates::utc(new \DateTimeImmutable((string) $value));
    }

    /** Az "admin" middleware: nem admin felhasználónak 403. */
    private function requireAdmin(): void
    {
        if (!$this->currentUser->user()->isAdmin()) {
            throw ApiException::forbidden('Nincs jogosultságod ehhez a területhez.');
        }
    }
}
