<?php

declare(strict_types=1);

namespace App\Business;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** Alkalmazáson belüli értesítés (a harang) létrehozása a vállalkozásnak. */
final class BusinessNotifications
{
    public function __construct(
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    public function notify(int $businessId, string $type, string $message, ?string $url = null): void
    {
        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $this->db->insert('business_notifications', [
            'business_id' => $businessId,
            'type' => $type,
            'message' => mb_substr($message, 0, 255),
            'url' => $url,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
    }
}
