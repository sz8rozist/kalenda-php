<?php

declare(strict_types=1);

namespace App\BookingPage;

use App\Business\BusinessAccess;
use App\Business\BusinessMapper;
use App\Dto\Request\BookingPageUpdateRequest;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * A foglalási oldal tartalma a vállalkozó felületén: bemutatkozó és tudnivalók szövege, foglalási módok (csoportos alkalmak,
 * bérlés). A logó / borítókép / munkatárs- és szolgáltatás-fotók a képtár (MinIO) fázisban jönnek.
 */
final class BookingPageService
{
    public function __construct(
        private readonly Connection $db,
        private readonly BusinessAccess $access,
        private readonly BusinessMapper $mapper,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, mixed> */
    public function show(int $businessId): array
    {
        return $this->present($businessId);
    }

    /**
     * Csak a megadott mezők változnak; a szövegek üres értékkel törölhetők.
     *
     * @param list<string> $present
     *
     * @return array<string, mixed>
     */
    public function update(int $businessId, BookingPageUpdateRequest $request, array $present): array
    {
        $this->access->owned($businessId);
        $given = static fn (string $f): bool => in_array($f, $present, true);
        $values = [];

        if ($given('description')) {
            $values['description'] = self::blankToNull($request->description);
        }
        if ($given('extra_info')) {
            $values['extra_info'] = self::blankToNull($request->extraInfo);
        }
        // A foglalási módok be-/kikapcsolása: bekapcsolni csak a csomagban szereplő funkciót lehet.
        foreach (['group_sessions_enabled' => ['group_sessions', $request->groupSessionsEnabled], 'rentals_enabled' => ['rentals', $request->rentalsEnabled]] as $column => [$feature, $value]) {
            if ($given($column) && $value !== null) {
                if ($value) {
                    $this->plans->requireFeature($businessId, $feature);
                }
                $values[$column] = (int) $value;
            }
        }

        if ($values !== []) {
            $this->db->update('businesses', $values + ['updated_at' => $this->clock->now()->format('Y-m-d H:i:s')], ['id' => $businessId]);
        }

        return $this->present($businessId);
    }

    /** @return array<string, mixed> */
    private function present(int $businessId): array
    {
        $business = $this->access->owned($businessId);
        // Az aktuális állapot közvetlenül az adatbázisból (a közvetlen UPDATE után az entitás-gyorsítótár elavult lehet).
        $row = $this->db->fetchAssociative('SELECT description, extra_info, group_sessions_enabled, rentals_enabled FROM businesses WHERE id = ?', [$businessId]) ?: [];

        return [
            'logo_url' => null,
            'cover_url' => null,
            'description' => $row['description'] ?? null,
            'extra_info' => $row['extra_info'] ?? null,
            'group_sessions_enabled' => (bool) ($row['group_sessions_enabled'] ?? false),
            'rentals_enabled' => (bool) ($row['rentals_enabled'] ?? false),
            'booking_url' => $this->mapper->bookingUrl($business),
        ];
    }

    private static function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
