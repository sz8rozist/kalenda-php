<?php

declare(strict_types=1);

namespace App\Campaigns;

use Doctrine\DBAL\Connection;

/** A `campaigns` és `campaign_recipients` tábla, valamint a kampány-közönség lekérdezései (SQL csak itt). */
final class CampaignRepository
{
    /** Csak a marketing-hozzájárulást adott, e-mail címes ügyfelek – a szegmens ezen belül szűr. */
    private const BASE = "c.email IS NOT NULL
        AND EXISTS (SELECT 1 FROM business_customers bc WHERE bc.business_id = :b AND bc.marketing_consent = 1 AND bc.customer_id = c.id)";

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $businessId, int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM campaigns WHERE id = ? AND business_id = ?', [$id, $businessId]);

        return $row === false ? null : $row;
    }

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public function page(int $businessId, int $limit, int $offset): array
    {
        return [
            'rows' => $this->db->fetchAllAssociative("SELECT * FROM campaigns WHERE business_id = ? ORDER BY created_at DESC, id DESC LIMIT {$limit} OFFSET {$offset}", [$businessId]),
            'total' => (int) $this->db->fetchOne('SELECT COUNT(*) FROM campaigns WHERE business_id = ?', [$businessId]),
        ];
    }

    /** @param array<string, mixed> $values */
    public function insert(array $values, string $stamp): int
    {
        $this->db->insert('campaigns', $values + ['created_at' => $stamp, 'updated_at' => $stamp]);

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function update(int $id, array $values, string $stamp): void
    {
        $this->db->update('campaigns', $values + ['updated_at' => $stamp], ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->delete('campaigns', ['id' => $id]);
    }

    public function sentSince(int $businessId, string $since): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM campaigns WHERE business_id = ? AND sent_at >= ?', [$businessId, $since]);
    }

    /** Atomikus állapotváltás: dupla kattintás se küldje ki kétszer (1 = megnyertük). */
    public function claimForSending(int $id): int
    {
        return (int) $this->db->executeStatement("UPDATE campaigns SET status = 'sending' WHERE id = ? AND status = 'draft'", [$id]);
    }

    public function consentCount(int $businessId): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM business_customers WHERE business_id = ? AND marketing_consent = 1', [$businessId]);
    }

    public function serviceBelongsTo(int $businessId, int $serviceId): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM services WHERE id = ? AND business_id = ?', [$serviceId, $businessId]);
    }

    /**
     * A szegmens szerinti címzettek, azonosító szerint rendezve.
     *
     * @return list<array{id: int, name: string, email: string}>
     */
    public function audience(int $businessId, string $type, string $since, int $serviceId, int $rewardPoints): array
    {
        $params = ['b' => $businessId];
        $has = static fn (string $extra): string => "EXISTS (SELECT 1 FROM appointments a WHERE a.customer_id = c.id AND a.business_id = :b {$extra})";
        $where = match ($type) {
            // Rég nem járt: volt megtartott foglalása, de az utóbbi időben (és előre) nincs se megtartott, se élő foglalása.
            'inactive' => $has("AND a.status = 'completed'") . ' AND NOT ' . $has("AND a.status IN ('completed', 'confirmed', 'pending') AND a.starts_at >= :since"),
            'service' => $has("AND a.status = 'completed' AND a.service_id = :service"),
            // Új vendég: az első foglalása az utóbbi időszakra esik.
            'new' => $has('AND a.starts_at >= :since') . ' AND NOT ' . $has('AND a.starts_at < :since'),
            'loyalty_reward' => '(SELECT COALESCE(SUM(t.points), 0) FROM loyalty_transactions t WHERE t.business_id = :b AND t.customer_id = c.id) >= :points',
            default => $has(''),
        };
        match ($type) {
            'inactive', 'new' => $params['since'] = $since,
            'service' => $params['service'] = $serviceId,
            'loyalty_reward' => $params['points'] = $rewardPoints,
            default => null,
        };

        return array_map(
            static fn (array $r) => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'email' => (string) $r['email']],
            $this->db->fetchAllAssociative('SELECT c.id, c.name, c.email FROM customers c WHERE ' . self::BASE . " AND {$where} ORDER BY c.id", $params),
        );
    }

    public function unsubscribeToken(int $businessId, int $customerId): ?string
    {
        $token = $this->db->fetchOne('SELECT unsubscribe_token FROM business_customers WHERE business_id = ? AND customer_id = ?', [$businessId, $customerId]);

        return $token === false || $token === null ? null : (string) $token;
    }

    public function recordRecipient(int $campaignId, int $customerId, string $email, ?string $sentAt, ?string $error, string $stamp): void
    {
        $this->db->executeStatement(
            'INSERT INTO campaign_recipients (campaign_id, customer_id, email, sent_at, error, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE sent_at = VALUES(sent_at), error = VALUES(error), updated_at = VALUES(updated_at)',
            [$campaignId, $customerId, $email, $sentAt, $error, $stamp, $stamp],
        );
    }
}
