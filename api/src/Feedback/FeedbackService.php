<?php

declare(strict_types=1);

namespace App\Feedback;

use App\Dto\Request\FeedbackCreateRequest;
use App\Http\ApiDates;
use App\Security\CurrentUser;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Hiba- és igénybejelentés: a bejelentkezett felhasználó (tulajdonos vagy munkatárs) jelezhet felénk, és látja, mi lett a
 * bejelentésével. A platform-admin ugyanezt a válasz-alakot kapja (+ beküldő és vállalkozás).
 */
final class FeedbackService
{
    public function __construct(
        private readonly Connection $db,
        private readonly CurrentUser $currentUser,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        return array_map(
            $this->present(...),
            $this->db->fetchAllAssociative('SELECT * FROM feedback_reports WHERE user_id = ? ORDER BY created_at DESC, id DESC', [$this->currentUser->user()->getId()]),
        );
    }

    /** @return array<string, mixed> */
    public function create(FeedbackCreateRequest $request): array
    {
        $userId = (int) $this->currentUser->user()->getId();
        $businessId = $this->db->fetchOne('SELECT id FROM businesses WHERE user_id = ? ORDER BY id LIMIT 1', [$userId]);
        if ($businessId === false) {
            $businessId = $this->db->fetchOne('SELECT business_id FROM staff WHERE user_id = ? ORDER BY id LIMIT 1', [$userId]);
        }
        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $this->db->insert('feedback_reports', [
            'user_id' => $userId, 'business_id' => $businessId === false ? null : (int) $businessId, 'type' => $request->type, 'subject' => $request->subject,
            'message' => $request->message, 'page_url' => $request->pageUrl === '' ? null : $request->pageUrl, 'status' => 'new', 'created_at' => $stamp, 'updated_at' => $stamp,
        ]);

        return $this->present($this->db->fetchAssociative('SELECT * FROM feedback_reports WHERE id = ?', [$this->db->lastInsertId()]) ?: []);
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array<string, mixed>
     */
    public function present(array $r): array
    {
        $utc = static fn (mixed $v): ?string => $v === null ? null : ApiDates::utc(new \DateTimeImmutable((string) $v));

        return [
            'id' => (int) $r['id'], 'user_id' => (int) $r['user_id'], 'business_id' => $r['business_id'] === null ? null : (int) $r['business_id'],
            'type' => $r['type'], 'subject' => $r['subject'], 'message' => $r['message'], 'page_url' => $r['page_url'], 'status' => $r['status'],
            'admin_response' => $r['admin_response'], 'responded_at' => $utc($r['responded_at']), 'created_at' => $utc($r['created_at']), 'updated_at' => $utc($r['updated_at']),
        ];
    }
}
