<?php

declare(strict_types=1);

namespace App\Auth;

use App\Entity\User;
use App\Security\AccessTokens;
use Doctrine\DBAL\Connection;

/** Felhasználói fiók törlése a hozzá tartozó tokenekkel és szerepkörökkel. */
final class UserAccounts
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccessTokens $tokens,
    ) {
    }

    public function delete(int $userId): void
    {
        $this->db->transactional(function () use ($userId): void {
            $this->tokens->deleteForUser($userId);
            // A szerepkör-kapcsolatok polimorfak (nincs rájuk idegen kulcs) – a Spatie HasRoles is így takarít törléskor.
            foreach (['model_has_roles', 'model_has_permissions'] as $table) {
                $this->db->executeStatement("DELETE FROM {$table} WHERE model_type = ? AND model_id = ?", [User::MORPH_TYPE, $userId]);
            }
            $this->db->executeStatement("DELETE FROM device_tokens WHERE owner_type = 'user' AND owner_id = ?", [$userId]);
            $this->db->executeStatement('DELETE FROM users WHERE id = ?', [$userId]);
        });
    }
}
