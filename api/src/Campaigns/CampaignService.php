<?php

declare(strict_types=1);

namespace App\Campaigns;

use App\Activity\ActivityLogger;
use App\Business\BusinessAccess;
use App\Dto\Request\CampaignPreviewRequest;
use App\Dto\Request\CampaignSaveRequest;
use App\Entity\Business;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Security\CurrentUser;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Marketing-kampányok (csomag: campaigns): csak a hozzájárulást adott ügyfeleknek, szegmens szerint. Kiküldés előtt piszkozat
 * (szerkeszthető, törölhető), utána nem.
 */
final class CampaignService
{
    /** Egy vállalkozás naponta legfeljebb ennyi kampányt küldhet ki (visszaélés ellen). */
    public const DAILY_LIMIT = 3;
    public const SEGMENTS = ['all', 'inactive', 'service', 'new', 'loyalty_reward'];

    public function __construct(
        private readonly CampaignRepository $campaigns,
        private readonly CampaignMailer $mailer,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly CurrentUser $currentUser,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly ActivityLogger $activity,
    ) {
    }

    /** @return array<string, mixed> */
    public function list(int $businessId, int $page, int $size): array
    {
        $this->authorize($businessId);
        $size = max(1, min(100, $size));
        $page = max(0, $page);
        $result = $this->campaigns->page($businessId, $size, $page * $size);

        return [
            'campaigns' => [
                'content' => array_map($this->present(...), $result['rows']),
                'page' => ['size' => $size, 'number' => $page, 'totalElements' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)],
            ],
            'consent_count' => $this->campaigns->consentCount($businessId),
            'daily_limit' => self::DAILY_LIMIT,
            'segments' => self::SEGMENTS,
        ];
    }

    /** @return array<string, mixed> */
    public function show(int $businessId, int $id): array
    {
        $this->authorize($businessId);

        return $this->present($this->find($businessId, $id));
    }

    /** Élő címzett-szám a szegmens-választóhoz. @return array<string, int> */
    public function preview(int $businessId, CampaignPreviewRequest $request): array
    {
        $business = $this->authorize($businessId);
        $segment = $this->checkSegment($businessId, $request->segment);

        return ['count' => count($this->audience($business, $segment))];
    }

    /** @return array<string, mixed> */
    public function create(int $businessId, CampaignSaveRequest $request): array
    {
        $this->authorize($businessId);
        $segment = $this->checkSegment($businessId, $request->segment);
        $id = $this->campaigns->insert([
            'business_id' => $businessId, 'name' => $request->name, 'subject' => $request->subject, 'body' => $request->body,
            'segment' => json_encode($segment, JSON_UNESCAPED_UNICODE), 'status' => 'draft', 'recipients_count' => 0,
            'created_by' => $this->currentUser->user()->getId(),
        ], $this->stamp());

        $row = $this->find($businessId, $id);
        $this->activity->record($businessId, 'created', 'Campaign', $id, 'Kampány: ' . $row['name'], ActivityLogger::snapshot($row, ['name', 'subject', 'status']));

        return $this->present($row);
    }

    /** @return array<string, mixed> */
    public function update(int $businessId, int $id, CampaignSaveRequest $request): array
    {
        $this->authorize($businessId);
        $campaign = $this->find($businessId, $id);
        $this->ensureDraft($campaign);
        $segment = $this->checkSegment($businessId, $request->segment);
        $this->campaigns->update($id, [
            'name' => $request->name, 'subject' => $request->subject, 'body' => $request->body,
            'segment' => json_encode($segment, JSON_UNESCAPED_UNICODE),
        ], $this->stamp());

        return $this->present($this->find($businessId, $id));
    }

    public function delete(int $businessId, int $id): void
    {
        $this->authorize($businessId);
        $this->ensureDraft($this->find($businessId, $id));
        $this->campaigns->delete($id);
    }

    /** Tesztlevél a bejelentkezett felhasználó saját címére. @return array<string, string> */
    public function sendTest(int $businessId, int $id): array
    {
        $this->authorize($businessId);
        $campaign = $this->find($businessId, $id);
        $email = $this->currentUser->user()->getEmail();
        $this->mailer->send($campaign, $this->businessRow($businessId), 'Teszt Vendég', $email, null);

        return ['sent_to' => $email];
    }

    /** @return array<string, mixed> */
    public function send(int $businessId, int $id): array
    {
        $business = $this->authorize($businessId);
        $campaign = $this->find($businessId, $id);
        if ($campaign['status'] !== 'draft') {
            throw ApiException::field('campaign', 'Ez a kampány már ki lett küldve.');
        }
        $todayStart = $this->clock->now()->format('Y-m-d 00:00:00');
        if ($this->campaigns->sentSince($businessId, $todayStart) >= self::DAILY_LIMIT) {
            throw ApiException::field('campaign', 'Naponta legfeljebb ' . self::DAILY_LIMIT . ' kampány küldhető ki.');
        }
        // Atomikus állapotváltás: dupla kattintás se küldje ki kétszer.
        if ($this->campaigns->claimForSending($id) === 0) {
            throw ApiException::field('campaign', 'Ez a kampány már ki lett küldve.');
        }

        $row = $this->businessRow($businessId);
        $count = 0;
        foreach ($this->audience($business, $this->segmentOf($campaign)) as $customer) {
            try {
                $this->mailer->send($campaign, $row, $customer['name'], $customer['email'], $this->campaigns->unsubscribeToken($businessId, $customer['id']));
                $this->campaigns->recordRecipient($id, $customer['id'], $customer['email'], $this->stamp(), null, $this->stamp());
                ++$count;
            } catch (\Throwable $e) {
                $this->logger->warning('Kampánylevél küldése sikertelen (kampány: {c}, ügyfél: {u})', ['c' => $id, 'u' => $customer['id'], 'exception' => $e]);
                $this->campaigns->recordRecipient($id, $customer['id'], $customer['email'], null, mb_substr($e->getMessage(), 0, 255), $this->stamp());
            }
        }
        $this->campaigns->update($id, ['status' => 'sent', 'sent_at' => $this->stamp(), 'recipients_count' => $count], $this->stamp());
        $this->activity->record($businessId, 'updated', 'Campaign', $id, 'Kampány: ' . $campaign['name'], ['status' => ['old' => 'draft', 'new' => 'sent'], 'recipients_count' => ['old' => 0, 'new' => $count]]);

        return ['campaign' => $this->present($this->find($businessId, $id)), 'recipients' => $count];
    }

    /**
     * A szegmens szerinti címzettek (e-mail címes, hozzájárulást adott ügyfelek).
     *
     * @param array{type: string, days?: int, service_id?: int} $segment
     *
     * @return list<array{id: int, name: string, email: string}>
     */
    private function audience(Business $business, array $segment): array
    {
        $businessId = (int) $business->getId();
        $days = max(1, (int) ($segment['days'] ?? 90));
        $since = $this->clock->now()->modify("-{$days} days")->format('Y-m-d H:i:s');
        $points = (int) $this->db->fetchOne('SELECT loyalty_reward_points FROM businesses WHERE id = ?', [$businessId]);

        return $this->campaigns->audience($businessId, $segment['type'], $since, (int) ($segment['service_id'] ?? 0), $points);
    }

    /**
     * A service szegmenshez szolgáltatás kell, és az a vállalkozásé legyen.
     *
     * @param array<string, mixed>|null $segment
     *
     * @return array{type: string, days?: int, service_id?: int}
     */
    private function checkSegment(int $businessId, ?array $segment): array
    {
        $type = $segment['type'] ?? null;
        if (!is_string($type) || !in_array($type, self::SEGMENTS, true)) {
            throw ApiException::field('segment.type', 'A mező értéke érvénytelen.');
        }
        $clean = ['type' => $type];
        if (isset($segment['days'])) {
            $days = $segment['days'];
            if (!is_int($days) || $days < 1 || $days > 3650) {
                throw ApiException::field('segment.days', 'Az értéknek 1 és 3650 között kell lennie.');
            }
            $clean['days'] = $days;
        }
        if ($type === 'service') {
            $serviceId = $segment['service_id'] ?? null;
            if ($serviceId === null) {
                throw ApiException::field('segment.service_id', 'A mező megadása kötelező.');
            }
            if (!is_int($serviceId) || $serviceId <= 0 || !$this->campaigns->serviceBelongsTo($businessId, $serviceId)) {
                throw ApiException::field('segment.service_id', 'A kiválasztott szolgáltatás érvénytelen.');
            }
            $clean['service_id'] = $serviceId;
        }

        return $clean;
    }

    /**
     * @param array<string, mixed> $campaign
     *
     * @return array{type: string, days?: int, service_id?: int}
     */
    private function segmentOf(array $campaign): array
    {
        $map = json_decode((string) $campaign['segment'], true);
        $segment = ['type' => is_array($map) && is_string($map['type'] ?? null) ? $map['type'] : 'all'];
        if (is_array($map) && isset($map['days'])) {
            $segment['days'] = (int) $map['days'];
        }
        if (is_array($map) && isset($map['service_id'])) {
            $segment['service_id'] = (int) $map['service_id'];
        }

        return $segment;
    }

    /**
     * @param array<string, mixed> $c
     *
     * @return array<string, mixed>
     */
    private function present(array $c): array
    {
        return [
            'id' => (int) $c['id'], 'name' => $c['name'], 'subject' => $c['subject'], 'body' => $c['body'],
            'segment' => $this->segmentOf($c), 'status' => $c['status'], 'recipients_count' => (int) $c['recipients_count'],
            'sent_at' => $c['sent_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($c['sent_at'])),
            'created_at' => $c['created_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($c['created_at'])),
        ];
    }

    private function authorize(int $businessId): Business
    {
        $business = $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'campaigns');

        return $business;
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        return $this->campaigns->find($businessId, $id) ?? throw ApiException::notFound('Nem található.');
    }

    private function ensureDraft(array $campaign): void
    {
        if ($campaign['status'] !== 'draft') {
            throw ApiException::field('campaign', 'Kiküldött kampány nem módosítható.');
        }
    }

    /** @return array<string, mixed> */
    private function businessRow(int $businessId): array
    {
        return $this->db->fetchAssociative('SELECT name, address, slug, email FROM businesses WHERE id = ?', [$businessId]) ?: [];
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
