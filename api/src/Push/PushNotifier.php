<?php

declare(strict_types=1);

namespace App\Push;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Push-értesítések a mobilalkalmazásnak. Sosem dob kivételt: a kiváltó művelet (foglalás, lemondás…) már megtörtént, a sikertelen
 * push nem buktathatja el. Az FCM által érvénytelennek jelölt tokeneket töröljük. FCM-beállítás nélkül nem csinál semmit.
 * (Ügyfél-eszközök – owner_type = customer – az ügyfél-app fázisában kerülnek ide; a Flutter-app csak vállalkozó + munkatárs.)
 */
final class PushNotifier
{
    public function __construct(
        private readonly FcmClient $fcm,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Vállalkozónak / munkatársnak: a felhasználók összes eszközére – csak ahol a belépési token még él (kijelentkezett /
     * lejárt tokenű eszközre nem megy).
     *
     * @param list<int>             $userIds
     * @param array<string, string> $data
     */
    public function toUsers(array $userIds, string $title, string $body, array $data = []): void
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($userIds === [] || !$this->fcm->enabled()) {
            return;
        }
        try {
            $devices = $this->db->fetchAllAssociative(
                "SELECT d.id, d.push_token FROM device_tokens d WHERE d.owner_type = 'user' AND d.owner_id IN (?)
                   AND (d.access_token_id IS NULL OR d.access_token_id IN (SELECT t.id FROM personal_access_tokens t WHERE t.expires_at IS NULL OR t.expires_at > ?))",
                [$userIds, $this->clock->now()->format('Y-m-d H:i:s')],
                [ArrayParameterType::INTEGER],
            );
            $stale = [];
            foreach ($devices as $device) {
                if ($this->fcm->send((string) $device['push_token'], $title, $body, $data) === FcmClient::UNREGISTERED) {
                    $stale[] = (int) $device['id'];
                }
            }
            if ($stale !== []) {
                $this->db->executeStatement('DELETE FROM device_tokens WHERE id IN (?)', [$stale], [ArrayParameterType::INTEGER]);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Push küldése sikertelen: {message}', ['message' => $e->getMessage()]);
        }
    }
}
