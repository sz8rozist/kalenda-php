<?php

declare(strict_types=1);

namespace App\Booking;

use Doctrine\DBAL\Connection;

/**
 * Egy foglalás és a hozzá tartozó sorok (szolgáltatás, munkatárs, ügyfél, vállalkozás, kiegészítők) betöltése –
 * a levelek és az ügyfél-oldali nézet közös kontextusa.
 */
final class AppointmentContextLoader
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @param array<string, mixed> $appointment
     *
     * @return array{appointment: array<string, mixed>, service: array<string, mixed>|null, staff: array<string, mixed>|null, customer: array<string, mixed>|null, business: array<string, mixed>|null, addons: list<array<string, mixed>>}
     */
    public function load(array $appointment): array
    {
        return [
            'appointment' => $appointment,
            'service' => $this->one('services', $appointment['service_id']),
            'staff' => $this->one('staff', $appointment['staff_id']),
            'customer' => $this->one('customers', $appointment['customer_id']),
            'business' => $this->one('businesses', $appointment['business_id']),
            'addons' => $this->db->fetchAllAssociative('SELECT * FROM appointment_addons WHERE appointment_id = ? ORDER BY id', [$appointment['id']]),
        ];
    }

    /** A csoportos alkalom megjegyzése (a szervező üzenete a levélben). */
    public function groupNotes(int $groupSessionId): ?string
    {
        $notes = $this->db->fetchOne('SELECT notes FROM group_sessions WHERE id = ?', [$groupSessionId]);

        return $notes === false || $notes === null || $notes === '' ? null : (string) $notes;
    }

    /** @return array<string, mixed>|null */
    private function one(string $table, mixed $id): ?array
    {
        if ($id === null) {
            return null;
        }
        $row = $this->db->fetchAssociative("SELECT * FROM {$table} WHERE id = ?", [$id]);

        return $row === false ? null : $row;
    }
}
