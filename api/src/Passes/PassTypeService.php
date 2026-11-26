<?php

declare(strict_types=1);

namespace App\Passes;

use App\Business\BusinessAccess;
use App\Dto\Request\PassCreateTypeRequest;
use App\Dto\Request\PassSellRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Payments\StripeClient;
use App\Security\CurrentUser;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Bérlet- és utalvány-konstrukciók, az eladott példányok listája, pultos eladás. Csak az ÚJ konstrukció és az eladás csomaghoz
 * kötött (passes): a már eladott bérletek downgrade után is beválthatók, kezelhetők.
 */
final class PassTypeService
{
    public function __construct(
        private readonly PassRepository $passes,
        private readonly PassSales $sales,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly CurrentUser $currentUser,
        private readonly StripeClient $stripe,
        #[Autowire('%app.stripe_feature_enabled%')] private readonly bool $stripeFeatureEnabled,
    ) {
    }

    /** @return array<string, mixed> */
    public function list(int $businessId): array
    {
        $this->access->owned($businessId);

        return [
            'pass_types' => array_map(fn (array $t) => $this->item($t, $this->passes->paidCount((int) $t['id'])), $this->passes->types($businessId)),
            'online_sales_available' => $this->stripeFeatureEnabled && $this->stripe->isConfigured(),
            'has_register' => $this->plans->hasFeature($businessId, 'register'),
        ];
    }

    /** Eladott (kifizetett) bérletek / utalványok, lapozva. @return array<string, mixed> */
    public function sold(int $businessId, int $page, int $size): array
    {
        $this->access->owned($businessId);
        $size = max(1, min(100, $size));
        $page = max(0, $page);
        $result = $this->passes->sold($businessId, $size, $page * $size);

        return ['passes' => [
            'content' => array_map($this->soldPass(...), $result['rows']),
            'page' => ['size' => $size, 'number' => $page, 'totalElements' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)],
        ]];
    }

    /** @return array<string, mixed> */
    public function create(int $businessId, PassCreateTypeRequest $request): array
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'passes');
        $isPass = $request->kind === 'pass';
        if ($isPass && $request->sessionsCount === null) {
            throw ApiException::field('sessions_count', 'A mező megadása kötelező.');
        }
        if (!$isPass && $request->valueHuf === null) {
            throw ApiException::field('value_huf', 'A mező megadása kötelező.');
        }
        if ($request->serviceId !== null && !$this->passes->serviceExists($businessId, $request->serviceId)) {
            throw ApiException::field('service_id', 'A kiválasztott szolgáltatás érvénytelen.');
        }
        $id = $this->passes->insertType([
            'business_id' => $businessId, 'kind' => $request->kind, 'name' => $request->name,
            'service_id' => $isPass ? $request->serviceId : null,
            'sessions_count' => $isPass ? $request->sessionsCount : null,
            'value_huf' => !$isPass ? $request->valueHuf : null,
            'price_huf' => $request->priceHuf, 'validity_days' => $request->validityDays, 'is_active' => 1,
        ], $this->stamp());

        return $this->item($this->find($businessId, $id), null);
    }

    /** Aktiválás / szüneteltetés. A már eladott példányokat nem érinti. @return array<string, mixed> */
    public function toggle(int $businessId, int $id): array
    {
        $this->access->owned($businessId);
        $type = $this->find($businessId, $id);
        $this->passes->setTypeActive($id, !(bool) $type['is_active'], $this->stamp());

        return $this->item($this->find($businessId, $id), null);
    }

    public function delete(int $businessId, int $id): void
    {
        $this->access->owned($businessId);
        $this->find($businessId, $id);
        // Eladott példányokkal nem törölhető – az élő kereteknek típus kell.
        if ($this->passes->paidCount($id) > 0) {
            throw ApiException::field('pass_type', 'Ebből a konstrukcióból már vásároltak – törlés helyett szüneteltesd.');
        }
        $this->passes->deleteType($id);
    }

    /** @return array<string, mixed> */
    public function sell(int $businessId, int $id, PassSellRequest $request): array
    {
        $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'passes');
        $type = $this->find($businessId, $id);
        $business = $this->db->fetchAssociative('SELECT * FROM businesses WHERE id = ?', [$businessId]) ?: [];

        return $this->soldPass($this->sales->sellAtDesk(
            $business, $type, (string) $request->paymentMethod, $request->purchaserEmail,
            $request->recipientName, $request->recipientEmail, $request->senderName, $request->giftMessage, $this->currentUser->user()->getId(),
        ));
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        return $this->passes->findType($businessId, $id) ?? throw ApiException::notFound('Nem található.');
    }

    /**
     * @param array<string, mixed> $t
     *
     * @return array<string, mixed>
     */
    private function item(array $t, ?int $soldCount): array
    {
        $serviceId = $t['service_id'] === null ? null : (int) $t['service_id'];
        $name = $serviceId === null ? null : $this->passes->serviceName($serviceId);

        return [
            'id' => (int) $t['id'], 'kind' => $t['kind'], 'name' => $t['name'],
            'service' => $name === null ? null : ['id' => $serviceId, 'name' => $name],
            'sessions_count' => $t['sessions_count'] === null ? null : (int) $t['sessions_count'],
            'value_huf' => $t['value_huf'] === null ? null : (int) $t['value_huf'],
            'price_huf' => (int) $t['price_huf'], 'validity_days' => (int) $t['validity_days'],
            'is_active' => (bool) $t['is_active'], 'sold_count' => $soldCount,
        ];
    }

    /**
     * @param array<string, mixed> $p
     *
     * @return array<string, mixed>
     */
    private function soldPass(array $p): array
    {
        $type = $this->passes->typeById((int) $p['pass_type_id']);

        return [
            'id' => (int) $p['id'], 'code' => $p['code'], 'name' => $type['name'] ?? null, 'kind' => $type['kind'] ?? null,
            'purchaser_email' => $p['purchaser_email'], 'recipient_name' => $p['recipient_name'],
            'sessions_remaining' => $p['sessions_remaining'] === null ? null : (int) $p['sessions_remaining'],
            'balance_huf' => $p['balance_huf'] === null ? null : (int) $p['balance_huf'],
            'expires_at' => $p['expires_at'] === null ? null : substr((string) $p['expires_at'], 0, 10),
            'source' => $p['source'],
            'created_at' => $p['created_at'] === null ? null : substr((string) $p['created_at'], 0, 10),
            'voucher_url' => $this->sales->voucherUrl($p),
        ];
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
