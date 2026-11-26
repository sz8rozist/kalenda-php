<?php

declare(strict_types=1);

namespace App\BookingPage;

use App\Business\BusinessAccess;
use App\Business\BusinessMapper;
use App\Dto\Request\BookingPageUpdateRequest;
use App\Http\ApiException;
use App\Media\MediaService;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * A foglalási oldal tartalma a vállalkozó felületén: bemutatkozó és tudnivalók szövege, foglalási módok (csoportos alkalmak,
 * bérlés), valamint a képek (logó, borító, munkatárs- és szolgáltatás-fotó): a képtárba ({@see MediaService}) kerülnek, az adatbázisban
 * csak az objektum-kulcs van; csere és törlés után a régi fájl is törlődik.
 */
final class BookingPageService
{
    public function __construct(
        private readonly Connection $db,
        private readonly BusinessAccess $access,
        private readonly BusinessMapper $mapper,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
        private readonly MediaService $media,
    ) {
    }

    private const LOGO_MAX = 600;
    private const COVER_WIDTH = 2000;
    private const COVER_HEIGHT = 900;
    private const PHOTO_MAX = 1000;

    // ─── Logó, borítókép ──────────────────────────────────────

    /** @return array<string, mixed> */
    public function uploadLogo(int $businessId, ?UploadedFile $file): array
    {
        if ($file === null) {
            throw ApiException::field('file', 'A mező megadása kötelező.');
        }
        return $this->replaceBusinessImage($businessId, 'logo_path', $file, self::LOGO_MAX, self::LOGO_MAX);
    }

    /** @return array<string, mixed> */
    public function deleteLogo(int $businessId): array
    {
        return $this->replaceBusinessImage($businessId, 'logo_path', null, 0, 0);
    }

    /** @return array<string, mixed> */
    public function uploadCover(int $businessId, ?UploadedFile $file): array
    {
        if ($file === null) {
            throw ApiException::field('file', 'A mező megadása kötelező.');
        }
        return $this->replaceBusinessImage($businessId, 'cover_path', $file, self::COVER_WIDTH, self::COVER_HEIGHT);
    }

    /** @return array<string, mixed> */
    public function deleteCover(int $businessId): array
    {
        return $this->replaceBusinessImage($businessId, 'cover_path', null, 0, 0);
    }

    // ─── Munkatárs-fotó (a pálya / terem is ide tartozik) és szolgáltatás-kép ────

    /** @return array{url: string|null} */
    public function uploadStaffPhoto(int $businessId, int $staffId, ?UploadedFile $file): array
    {
        if ($file === null) {
            throw ApiException::field('file', 'A mező megadása kötelező.');
        }
        return $this->replaceRowImage($businessId, 'staff', $staffId, 'photo_path', 'staff', $file);
    }

    /** @return array{url: string|null} */
    public function deleteStaffPhoto(int $businessId, int $staffId): array
    {
        return $this->replaceRowImage($businessId, 'staff', $staffId, 'photo_path', 'staff', null);
    }

    /** @return array{url: string|null} */
    public function uploadServiceImage(int $businessId, int $serviceId, ?UploadedFile $file): array
    {
        if ($file === null) {
            throw ApiException::field('file', 'A mező megadása kötelező.');
        }
        return $this->replaceRowImage($businessId, 'services', $serviceId, 'image_path', 'services', $file);
    }

    /** @return array{url: string|null} */
    public function deleteServiceImage(int $businessId, int $serviceId): array
    {
        return $this->replaceRowImage($businessId, 'services', $serviceId, 'image_path', 'services', null);
    }

    /**
     * Új kép mentése, a kulcs beállítása, majd a régi fájl törlése (ebben a sorrendben: hiba esetén a régi kép megmarad).
     * A null fájl = törlés.
     *
     * @return array<string, mixed>
     */
    private function replaceBusinessImage(int $businessId, string $column, ?UploadedFile $file, int $maxWidth, int $maxHeight): array
    {
        $this->access->owned($businessId);
        $old = $this->db->fetchOne("SELECT {$column} FROM businesses WHERE id = ?", [$businessId]);
        $new = $file === null ? null : $this->media->storeImage($file, 'branding', $maxWidth, $maxHeight);
        $this->db->update('businesses', [$column => $new, 'updated_at' => $this->clock->now()->format('Y-m-d H:i:s')], ['id' => $businessId]);
        $this->media->delete($old === false ? null : (string) $old);

        return $this->present($businessId);
    }

    /** @return array{url: string|null} */
    private function replaceRowImage(int $businessId, string $table, int $id, string $column, string $directory, ?UploadedFile $file): array
    {
        $this->access->owned($businessId);
        $row = $this->db->fetchAssociative("SELECT id, {$column} FROM {$table} WHERE id = ? AND business_id = ?", [$id, $businessId]);
        if ($row === false) {
            throw ApiException::notFound();
        }
        $new = $file === null ? null : $this->media->storeImage($file, $directory, self::PHOTO_MAX, self::PHOTO_MAX);
        $this->db->update($table, [$column => $new, 'updated_at' => $this->clock->now()->format('Y-m-d H:i:s')], ['id' => $id]);
        $this->media->delete($row[$column]);

        return ['url' => MediaService::url($new)];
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
        $row = $this->db->fetchAssociative('SELECT logo_path, cover_path, description, extra_info, group_sessions_enabled, rentals_enabled FROM businesses WHERE id = ?', [$businessId]) ?: [];

        return [
            'logo_url' => MediaService::url($row['logo_path'] ?? null),
            'cover_url' => MediaService::url($row['cover_path'] ?? null),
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
