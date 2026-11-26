<?php

declare(strict_types=1);

namespace App\Business;

use App\Http\ApiDates;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** Alkalmazáson belüli értesítések (a vállalkozói felület harang-ikonja). */
final class NotificationService
{
    private const LIMIT = 30;

    public function __construct(
        private readonly Connection $db,
        private readonly BusinessAccess $access,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array{notifications: list<array<string, mixed>>, unread_count: int} */
    public function list(int $businessId): array
    {
        $this->access->owned($businessId);

        $rows = $this->db->fetchAllAssociative(
            'SELECT id, type, message, url, read_at, created_at FROM business_notifications WHERE business_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . self::LIMIT,
            [$businessId],
        );

        return [
            'notifications' => array_map(static fn (array $n) => [
                'id' => (int) $n['id'],
                'type' => $n['type'],
                'message' => $n['message'],
                'url' => $n['url'],
                'read_at' => ApiDates::utc($n['read_at'] === null ? null : new \DateTimeImmutable($n['read_at'])),
                'created_at' => ApiDates::utc($n['created_at'] === null ? null : new \DateTimeImmutable($n['created_at'])),
            ], $rows),
            'unread_count' => (int) $this->db->fetchOne('SELECT COUNT(*) FROM business_notifications WHERE business_id = ? AND read_at IS NULL', [$businessId]),
        ];
    }

    public function markAllRead(int $businessId): void
    {
        $this->access->owned($businessId);
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $this->db->executeStatement(
            'UPDATE business_notifications SET read_at = ?, updated_at = ? WHERE business_id = ? AND read_at IS NULL',
            [$now, $now, $businessId],
        );
    }
}
