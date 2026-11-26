<?php

declare(strict_types=1);

namespace App\Devices;

use App\Dto\Request\DeviceRegisterRequest;
use App\Http\ApiException;
use App\Security\CurrentUser;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** A mobil eszközök push-tokenjeinek nyilvántartása (vállalkozó / munkatárs). */
final class DeviceService
{
    public function __construct(
        private readonly Connection $db,
        private readonly CurrentUser $currentUser,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Ugyanaz a token újraregisztrálva átkerül az új gazdához (más fiókkal lépett be). A belépéshez kiadott API-token azonosítója
     * kijelentkezéskor törli az eszközt.
     *
     * @return array{id: int, platform: string}
     */
    public function register(DeviceRegisterRequest $request): array
    {
        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $hash = hash('sha256', (string) $request->pushToken);
        $values = [
            'owner_type' => 'user', 'owner_id' => $this->currentUser->user()->getId(), 'email' => null, 'push_token' => $request->pushToken,
            'token_hash' => $hash, 'platform' => $request->platform, 'locale' => $request->locale, 'app_version' => $request->appVersion,
            'access_token_id' => $this->currentUser->tokenId(), 'updated_at' => $stamp,
        ];
        $id = $this->db->fetchOne('SELECT id FROM device_tokens WHERE token_hash = ?', [$hash]);
        if ($id === false) {
            $this->db->insert('device_tokens', $values + ['created_at' => $stamp]);
            $id = $this->db->lastInsertId();
        } else {
            $this->db->update('device_tokens', $values, ['id' => $id]);
        }

        return ['id' => (int) $id, 'platform' => (string) $request->platform];
    }

    public function unregister(int $id): void
    {
        $deleted = $this->db->executeStatement("DELETE FROM device_tokens WHERE id = ? AND owner_type = 'user' AND owner_id = ?", [$id, $this->currentUser->user()->getId()]);
        if ($deleted === 0) {
            throw new ApiException(404, 'Not found.');
        }
    }
}
