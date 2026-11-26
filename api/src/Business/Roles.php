<?php

declare(strict_types=1);

namespace App\Business;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** Spatie-szerepkörök (owner, staff) – a felület nem ebből dönt, de a séma vezeti. */
final class Roles
{
    public const OWNER = 'owner';
    public const STAFF = 'staff';
    private const GUARD = 'web';

    public function __construct(
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /** `$user->assignRole(…)` – ha már megvan, nincs teendő. */
    public function assign(int $userId, string $roleName): void
    {
        $roleId = $this->db->fetchOne('SELECT id FROM roles WHERE name = ? AND guard_name = ?', [$roleName, self::GUARD]);
        if ($roleId === false) {
            $stamp = $this->clock->now()->format('Y-m-d H:i:s');
            $this->db->insert('roles', ['name' => $roleName, 'guard_name' => self::GUARD, 'created_at' => $stamp, 'updated_at' => $stamp]);
            $roleId = $this->db->lastInsertId();
        }
        $this->db->executeStatement(
            'INSERT IGNORE INTO model_has_roles (role_id, model_type, model_id) VALUES (?, ?, ?)',
            [$roleId, User::MORPH_TYPE, $userId],
        );
    }
}
