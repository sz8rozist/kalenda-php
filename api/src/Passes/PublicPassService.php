<?php

declare(strict_types=1);

namespace App\Passes;

use App\Business\BusinessMapper;
use App\Http\ApiException;
use App\Payments\StripePayments;
use App\PublicBooking\PublicBusinesses;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Bérlet / utalvány megtekintése a kitalálhatatlan uuid-dal (sosem a sorszámú azonosítóval): a válasz a beváltási kódot is
 * tartalmazza, ami pénzt ér. Az online vásárlás (Stripe Checkout) az 5. fázisban jön.
 */
final class PublicPassService
{
    public function __construct(
        private readonly PassRepository $passes,
        private readonly Connection $db,
        private readonly PublicBusinesses $businesses,
        private readonly PassSales $sales,
        private readonly StripePayments $stripePayments,
        private readonly BusinessMapper $mapper,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.stripe_feature_enabled%')] private readonly bool $stripeFeatureEnabled,
    ) {
    }

    /**
     * Online vásárlás indítása a nyilvános oldalról: a keret már most beáll, de amíg payment_status = pending, nem váltható be;
     * a lejárat a FIZETÉSKOR indul, nem a félbehagyott checkouttól.
     *
     * @param array<string, mixed> $request passTypeId, email, recipientName, recipientEmail, senderName, giftMessage
     *
     * @return array{url: string}
     */
    public function checkout(string $slug, array $request): array
    {
        $business = $this->businesses->activeBySlug($slug);
        if (!$this->stripeFeatureEnabled) {
            throw new ApiException(409, 'A bérlet/utalvány-vásárlás jelenleg nem elérhető.');
        }
        if (!$this->mapper->onlinePaymentsEnabled($business)) {
            throw new ApiException(409, 'Ez a vállalkozás jelenleg nem fogad online fizetést.');
        }
        $type = $this->passes->findType((int) $business->getId(), (int) $request['pass_type_id']);
        if ($type === null || !(bool) $type['is_active']) {
            throw ApiException::notFound('Nem található.');
        }
        $id = $this->sales->newPass(
            (int) $business->getId(), $type, (string) $request['email'], 'online',
            $request['recipient_name'] ?? null, $request['recipient_email'] ?? null, $request['sender_name'] ?? null, $request['gift_message'] ?? null,
        );
        try {
            $session = $this->stripePayments->createPassCheckout($this->passes->findById($id) ?? []);
            $this->passes->updatePass($id, ['stripe_session_id' => $session['session_id']], date('Y-m-d H:i:s'));

            return ['url' => $session['url']];
        } catch (\Throwable $e) {
            $this->logger->error('Bérlet checkout hiba', ['exception' => $e]);
            throw new ApiException(502, 'A fizetés indítása nem sikerült. Próbáld újra.');
        }
    }

    /** @return array<string, mixed> */
    public function show(string $uuid): array
    {
        $pass = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) === 1 ? $this->passes->findByUuid(strtolower($uuid)) : null;
        if ($pass === null) {
            throw ApiException::notFound('Nem található.');
        }
        // Ha a webhook még nem dolgozta fel a fizetést, maga ellenőrzi (a session a bérlethez tartozik-e és kifizetett-e).
        if ($pass['payment_status'] !== 'paid' && ($pass['stripe_session_id'] ?? '') !== '' && $this->isSessionPaid($pass)) {
            $this->sales->markPaid((int) $pass['id'], 'online');
            $pass = $this->passes->findById((int) $pass['id']) ?? $pass;
        }
        $business = $this->db->fetchAssociative('SELECT name, slug, address, city, phone FROM businesses WHERE id = ?', [$pass['business_id']]) ?: [];
        $type = $this->passes->typeById((int) $pass['pass_type_id']);
        $paid = $pass['payment_status'] === 'paid';

        // Kifizetetlen bérlet kódja nem jelenik meg.
        return [
            'paid' => $paid,
            'pass' => !$paid ? null : [
                'code' => $pass['code'], 'name' => $type['name'] ?? null, 'kind' => $type['kind'] ?? null,
                'service' => ($type['service_id'] ?? null) === null ? null : $this->passes->serviceName((int) $type['service_id']),
                'sessions_remaining' => $pass['sessions_remaining'] === null ? null : (int) $pass['sessions_remaining'],
                'balance_huf' => $pass['balance_huf'] === null ? null : (int) $pass['balance_huf'],
                'expires_at' => $pass['expires_at'] === null ? null : substr((string) $pass['expires_at'], 0, 10),
                'recipient_name' => $pass['recipient_name'], 'sender_name' => $pass['sender_name'], 'gift_message' => $pass['gift_message'],
            ],
            'business' => [
                'name' => $business['name'] ?? null, 'slug' => $business['slug'] ?? null, 'address' => $business['address'] ?? null,
                'city' => $business['city'] ?? null, 'phone' => $business['phone'] ?? null,
            ],
        ];
    }

    /** A session kifizetett-e, és ehhez a bérlethez tartozik-e. @param array<string, mixed> $pass */
    private function isSessionPaid(array $pass): bool
    {
        $session = $this->stripePayments->retrieveCheckoutSession((string) $pass['stripe_session_id'], (int) $pass['business_id']);

        return $session !== null && ($session['payment_status'] ?? null) === 'paid' && (string) ($session['metadata']['customer_pass_id'] ?? '') === (string) $pass['id'];
    }
}
