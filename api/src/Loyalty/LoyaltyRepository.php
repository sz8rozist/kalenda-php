<?php

declare(strict_types=1);

namespace App\Loyalty;

use Doctrine\DBAL\Connection;

/** A `loyalty_transactions` tábla és a hűségprogram beállításai (SQL csak itt). */
final class LoyaltyRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function balance(int $businessId, int $customerId): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(SUM(points), 0) FROM loyalty_transactions WHERE business_id = ? AND customer_id = ?', [$businessId, $customerId]);
    }

    public function outstanding(int $businessId): int
    {
        return (int) $this->db->fetchOne('SELECT COALESCE(SUM(points), 0) FROM loyalty_transactions WHERE business_id = ?', [$businessId]);
    }

    /** Sorzár az ügyfél napló-soraira, hogy két párhuzamos beváltás ne vigye mínuszba (tranzakcióban hívandó). */
    public function lockForCustomer(int $businessId, int $customerId): void
    {
        $this->db->fetchFirstColumn('SELECT id FROM loyalty_transactions WHERE business_id = ? AND customer_id = ? FOR UPDATE', [$businessId, $customerId]);
    }

    public function insert(int $businessId, int $customerId, int $points, string $reason, ?int $appointmentId, ?string $note, ?int $userId, string $stamp): void
    {
        $this->db->insert('loyalty_transactions', [
            'business_id' => $businessId, 'customer_id' => $customerId, 'points' => $points, 'reason' => $reason,
            'appointment_id' => $appointmentId, 'note' => $note, 'created_by' => $userId, 'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
    }

    /** Ranglista: egyenleg szerint csökkenően. @return list<array<string, mixed>> */
    public function leaderboard(int $businessId, int $limit): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT t.customer_id, c.name, c.email, SUM(t.points) AS balance, SUM(CASE WHEN t.points > 0 THEN t.points ELSE 0 END) AS earned
             FROM loyalty_transactions t LEFT JOIN customers c ON c.id = t.customer_id
             WHERE t.business_id = ? GROUP BY t.customer_id, c.name, c.email ORDER BY SUM(t.points) DESC LIMIT {$limit}",
            [$businessId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $businessId, int $limit): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT t.id, t.customer_id, t.points, t.reason, t.note, t.created_at, c.name AS customer_name
             FROM loyalty_transactions t LEFT JOIN customers c ON c.id = t.customer_id
             WHERE t.business_id = ? ORDER BY t.created_at DESC, t.id DESC LIMIT {$limit}",
            [$businessId],
        );
    }

    public function redeemedSince(int $businessId, string $since): int
    {
        return (int) $this->db->fetchOne("SELECT COUNT(*) FROM loyalty_transactions WHERE business_id = ? AND reason = 'redeem' AND created_at >= ?", [$businessId, $since]);
    }

    /** @return array<string, mixed> */
    public function settings(int $businessId): array
    {
        return $this->db->fetchAssociative(
            'SELECT loyalty_enabled, loyalty_points_per_1000_huf, loyalty_reward_points, loyalty_reward_value_huf FROM businesses WHERE id = ?',
            [$businessId],
        ) ?: [];
    }

    /** @param array<string, mixed> $values */
    public function updateSettings(int $businessId, array $values, string $stamp): void
    {
        $this->db->update('businesses', $values + ['updated_at' => $stamp], ['id' => $businessId]);
    }

    /** Atomikus „lefoglalás”: a hűségpont egy foglalásért csak egyszer jár (1 = most nyertük el). */
    public function claimAward(int $appointmentId, string $stamp): int
    {
        return (int) $this->db->executeStatement('UPDATE appointments SET loyalty_awarded_at = ? WHERE id = ? AND loyalty_awarded_at IS NULL', [$stamp, $appointmentId]);
    }

    /** Lezárt, de még nem jóváírt foglalások hűségprogramos vállalkozásnál (tömeges lezárás után). @return list<int> */
    public function pendingAwardIds(string $since): array
    {
        return array_map('intval', $this->db->fetchFirstColumn(
            "SELECT a.id FROM appointments a JOIN businesses b ON b.id = a.business_id
             WHERE a.status = 'completed' AND a.ends_at >= ? AND a.loyalty_awarded_at IS NULL AND a.customer_id IS NOT NULL AND b.loyalty_enabled = 1",
            [$since],
        ));
    }

    public function serviceName(int $serviceId): ?string
    {
        $name = $this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$serviceId]);

        return $name === false ? null : (string) $name;
    }
}
