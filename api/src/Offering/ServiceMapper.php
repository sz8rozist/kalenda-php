<?php

declare(strict_types=1);

namespace App\Offering;

use App\Media\MediaService;

/** A szolgáltatás a felületnek (Java ServiceResponse). A recept (materials, margin) a készlet-fázisban jön. */
final class ServiceMapper
{
    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function toArray(array $row, ?int $appointmentsCount = null): array
    {
        $data = [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'description' => $row['description'],
            'duration_minutes' => (int) $row['duration_minutes'],
            'price_huf' => $row['price_huf'] === null ? null : (int) $row['price_huf'],
            'deposit_type' => $row['deposit_type'],
            'deposit_percentage' => $row['deposit_percentage'] === null ? null : (int) $row['deposit_percentage'],
            'color' => $row['color'],
            'buffer_time_before' => (int) $row['buffer_time_before'],
            'buffer_time_after' => (int) $row['buffer_time_after'],
            'is_active' => (bool) $row['is_active'],
            'is_group' => (bool) $row['is_group'],
            'is_rental' => (bool) $row['is_rental'],
            'max_duration_minutes' => $row['max_duration_minutes'] === null ? null : (int) $row['max_duration_minutes'],
            'duration_step_minutes' => $row['duration_step_minutes'] === null ? null : (int) $row['duration_step_minutes'],
            'image_url' => MediaService::url($row['image_path'] ?? null),
        ];
        if ($appointmentsCount !== null) {
            $data['appointments_count'] = $appointmentsCount;
        }

        return $data;
    }
}
