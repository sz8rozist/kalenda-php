<?php

declare(strict_types=1);

namespace App\Staff;

use App\Media\MediaService;

/** A munkatárs a felületnek (Java StaffResponse). A bér-adatok (pay_*) a bér-fázisé, a naptár-feed token a naptár-szinkroné – ide nem kerülnek. */
final class StaffMapper
{
    /**
     * @param array<string, mixed>              $row
     * @param list<int>                         $serviceIds
     * @param array{total: int, upcoming: int}|null $counts
     *
     * @return array<string, mixed>
     */
    public static function toArray(array $row, array $serviceIds, ?array $counts = null): array
    {
        $data = [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'bio' => $row['bio'],
            'color' => $row['color'],
            'is_active' => (bool) $row['is_active'],
            'kind' => $row['kind'],
            'photo_url' => MediaService::url($row['photo_path'] ?? null),
            'has_account' => $row['user_id'] !== null,
            'service_ids' => $serviceIds,
        ];
        if ($counts !== null) {
            $data['appointments_count'] = $counts['total'];
            $data['upcoming_appointments_count'] = $counts['upcoming'];
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $hour
     *
     * @return array{day_of_week: int, start_at: ?string, end_at: ?string, is_day_off: bool}
     */
    public static function hour(array $hour): array
    {
        $off = (bool) $hour['is_day_off'];

        return [
            'day_of_week' => (int) $hour['day_of_week'],
            'start_at' => $off ? null : substr((string) $hour['start_at'], 0, 5),
            'end_at' => $off ? null : substr((string) $hour['end_at'], 0, 5),
            'is_day_off' => $off,
        ];
    }
}
