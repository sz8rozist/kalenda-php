<?php

declare(strict_types=1);

namespace App\Booking;

use App\Http\ApiDates;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Foglalás → JSON (a Laravel AppointmentResource). A szolgáltatás / munkatárs / ügyfél sorait kötegelve tölti be,
 * hogy a lista ne kérdezzen foglalásonként.
 */
final class AppointmentMapper
{
    public function __construct(
        private readonly Connection $db,
        private readonly AppointmentRepository $appointments,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    public function mapAll(array $rows, bool $withAddons = false): array
    {
        $services = $this->byId('services', array_column($rows, 'service_id'));
        $staff = $this->byId('staff', array_column($rows, 'staff_id'));
        $customers = $this->byId('customers', array_filter(array_column($rows, 'customer_id'), static fn ($v) => $v !== null));
        $addons = $withAddons ? $this->appointments->addonsFor(array_map(static fn (array $r) => (int) $r['id'], $rows)) : null;

        return array_map(fn (array $a) => $this->build(
            $a,
            $services[(int) $a['service_id']] ?? null,
            $staff[(int) $a['staff_id']] ?? null,
            $a['customer_id'] === null ? null : ($customers[(int) $a['customer_id']] ?? null),
            $addons === null ? null : ($addons[(int) $a['id']] ?? []),
        ), $rows);
    }

    /**
     * @param array<string, mixed> $appointment
     *
     * @return array<string, mixed>
     */
    public function map(array $appointment, bool $withAddons = false): array
    {
        return $this->mapAll([$appointment], $withAddons)[0];
    }

    /**
     * @param array<string, mixed>                    $a
     * @param array<string, mixed>|null               $service
     * @param array<string, mixed>|null               $staff
     * @param array<string, mixed>|null               $customer
     * @param list<array<string, mixed>>|null         $addons
     *
     * @return array<string, mixed>
     */
    private function build(array $a, ?array $service, ?array $staff, ?array $customer, ?array $addons): array
    {
        $data = [
            'id' => (int) $a['id'],
            'starts_at' => ApiDates::local(new \DateTimeImmutable($a['starts_at'])),
            'ends_at' => ApiDates::local(new \DateTimeImmutable($a['ends_at'])),
            'status' => $a['status'],
            'notes' => $a['notes'],
            'total_price_huf' => self::int($a['total_price_huf']),
            'addons_price_huf' => (int) $a['addons_price_huf'],
            'payment_status' => $a['payment_status'],
            'payment_amount_huf' => self::int($a['payment_amount_huf']),
            'paid_at' => self::utc($a['paid_at']),
            'refunded_at' => self::utc($a['refunded_at']),
            'refund_amount_huf' => self::int($a['refund_amount_huf']),
            'customer_pass_id' => self::int($a['customer_pass_id']),
            'group_session_id' => self::int($a['group_session_id']),
            'service' => $service === null ? null : ['id' => (int) $service['id'], 'name' => $service['name'], 'color' => $service['color'], 'duration_minutes' => (int) $service['duration_minutes']],
            'staff' => $staff === null ? null : ['id' => (int) $staff['id'], 'name' => $staff['name'], 'color' => $staff['color']],
            'customer' => $customer === null ? null : ['id' => (int) $customer['id'], 'name' => $customer['name'], 'email' => $customer['email'], 'phone' => $customer['phone']],
        ];
        if ($addons !== null) {
            $data['addons'] = array_map(static fn (array $x) => ['name' => $x['name'], 'price_huf' => (int) $x['price_huf'], 'duration_minutes' => (int) $x['duration_minutes']], $addons);
        }
        $data['created_at'] = self::utc($a['created_at']);

        return $data;
    }

    /**
     * @param list<mixed> $ids
     *
     * @return array<int, array<string, mixed>>
     */
    private function byId(string $table, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $map = [];
        foreach ($this->db->fetchAllAssociative("SELECT * FROM {$table} WHERE id IN (?)", [$ids], [ArrayParameterType::INTEGER]) as $row) {
            $map[(int) $row['id']] = $row;
        }

        return $map;
    }

    private static function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private static function utc(mixed $value): ?string
    {
        return $value === null ? null : ApiDates::utc(new \DateTimeImmutable((string) $value));
    }
}
