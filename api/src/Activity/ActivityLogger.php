<?php

declare(strict_types=1);

namespace App\Activity;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * A tevékenységnapló írója: a fontosabb üzleti adatok létrehozását, módosítását és törlését naplózza az `activity_logs` táblába
 * (a Java-oldalon ezt egy Hibernate-figyelő végzi; itt a szolgáltatások hívják kifejezetten). A napló írásának hibája sosem
 * akasztja meg a műveletet. A szereplő: a bejelentkezett felhasználó (tulajdonos / munkatárs), kérésben felhasználó nélkül a vendég,
 * egyébként a rendszer.
 */
final class ActivityLogger
{
    private const MAX_VALUE_LENGTH = 500;

    public function __construct(
        private readonly Connection $db,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly RequestStack $requests,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, array{old?: mixed, new?: mixed}> $changes oszlop → {old, new}
     */
    public function record(int $businessId, string $action, string $subjectType, ?int $subjectId, ?string $label, array $changes = []): void
    {
        try {
            $user = $this->tokenStorage->getToken()?->getUser();
            $userId = $user instanceof User ? $user->getId() : null;
            $request = $this->requests->getCurrentRequest();
            if ($userId !== null) {
                $name = $this->db->fetchOne('SELECT name FROM users WHERE id = ?', [$userId]) ?: null;
                $owner = (bool) $this->db->fetchOne('SELECT 1 FROM businesses WHERE id = ? AND user_id = ?', [$businessId, $userId]);
                $actorType = $owner ? 'owner' : 'staff';
            } else {
                $name = null;
                $actorType = $request !== null ? 'customer' : 'system';
            }
            $this->db->insert('activity_logs', [
                'business_id' => $businessId, 'user_id' => $userId, 'actor_type' => $actorType, 'actor_name' => $name, 'action' => $action,
                'subject_type' => $subjectType, 'subject_id' => $subjectId, 'subject_label' => $label === null ? null : mb_substr($label, 0, 255),
                'changes' => $changes === [] ? null : json_encode($changes, JSON_UNESCAPED_UNICODE), 'ip' => $request?->getClientIp(),
                'created_at' => $this->clock->now()->format('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning('Tevékenységnapló írása sikertelen', ['exception' => $e]);
        }
    }

    /**
     * Létrehozáskor / törléskor: a nem üres naplózható mezők új értéke.
     *
     * @param array<string, mixed> $row
     * @param list<string>         $fields
     *
     * @return array<string, array{new: mixed}>
     */
    public static function snapshot(array $row, array $fields): array
    {
        $changes = [];
        foreach ($fields as $f) {
            $v = self::value($row[$f] ?? null);
            if ($v !== null && $v !== '') {
                $changes[$f] = ['new' => $v];
            }
        }

        return $changes;
    }

    /**
     * Módosításkor: csak a ténylegesen változott naplózható mezők régi / új értéke.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     * @param list<string>         $fields
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function diff(array $old, array $new, array $fields): array
    {
        $changes = [];
        foreach ($fields as $f) {
            if (!array_key_exists($f, $new)) {
                continue;
            }
            $before = self::value($old[$f] ?? null);
            $after = self::value($new[$f]);
            if ($before !== $after) {
                $changes[$f] = ['old' => $before, 'new' => $after];
            }
        }

        return $changes;
    }

    private static function value(mixed $v): mixed
    {
        if (is_string($v)) {
            return mb_strlen($v) <= self::MAX_VALUE_LENGTH ? $v : mb_substr($v, 0, self::MAX_VALUE_LENGTH);
        }

        return $v;
    }
}
