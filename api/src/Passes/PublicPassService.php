<?php

declare(strict_types=1);

namespace App\Passes;

use App\Http\ApiException;
use Doctrine\DBAL\Connection;

/**
 * Bérlet / utalvány megtekintése a kitalálhatatlan uuid-dal (sosem a sorszámú azonosítóval): a válasz a beváltási kódot is
 * tartalmazza, ami pénzt ér. Az online vásárlás (Stripe Checkout) az 5. fázisban jön.
 */
final class PublicPassService
{
    public function __construct(
        private readonly PassRepository $passes,
        private readonly Connection $db,
    ) {
    }

    /** @return array<string, mixed> */
    public function show(string $uuid): array
    {
        $pass = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) === 1 ? $this->passes->findByUuid(strtolower($uuid)) : null;
        if ($pass === null) {
            throw ApiException::notFound('Nem található.');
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
}
