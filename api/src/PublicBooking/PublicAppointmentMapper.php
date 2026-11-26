<?php

declare(strict_types=1);

namespace App\PublicBooking;

use App\Booking\AppointmentContextLoader;
use App\Booking\AppointmentPolicy;
use App\Business\Deposits;
use App\Entity\Business;
use App\Http\ApiDates;
use App\Repository\BusinessRepository;
use Psr\Clock\ClockInterface;

/**
 * A foglalás az ügyfél nézetében (a Laravel PublicAppointmentResource) – a kezelő / lemondó linkről (kitalálhatatlan
 * token) érhető el, ezért csak a saját foglalása adatait tartalmazza. Az időpontok helyi idők, jelölés nélkül.
 */
final class PublicAppointmentMapper
{
    public function __construct(
        private readonly AppointmentContextLoader $loader,
        private readonly BusinessRepository $businesses,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $a
     *
     * @return array<string, mixed>
     */
    public function map(array $a): array
    {
        $ctx = $this->loader->load($a);
        $business = $this->businesses->find((int) $a['business_id']);
        $now = $this->clock->now();
        $starts = new \DateTimeImmutable($a['starts_at']);
        $kind = $a['group_session_id'] !== null ? 'group' : (($ctx['service']['is_rental'] ?? 0) ? 'rental' : 'single');

        return [
            'starts_at' => ApiDates::local($starts),
            'ends_at' => ApiDates::local(new \DateTimeImmutable($a['ends_at'])),
            'status' => $a['status'],
            'notes' => $a['notes'],
            'total_price_huf' => $a['total_price_huf'] === null ? null : (int) $a['total_price_huf'],
            // Az azonosítók a nyilvános vállalkozás-adatban is szerepelnek – az "Újrafoglalás" link ezekkel választja elő ugyanazt.
            'service' => ['id' => (int) $a['service_id'], 'name' => $ctx['service']['name'] ?? null, 'duration_minutes' => isset($ctx['service']) ? (int) $ctx['service']['duration_minutes'] : null],
            'staff' => ['id' => (int) $a['staff_id'], 'name' => $ctx['staff']['name'] ?? null],
            'customer' => ['name' => $ctx['customer']['name'] ?? null, 'email' => $ctx['customer']['email'] ?? null],
            'addons' => array_map(static fn (array $x) => ['name' => $x['name'], 'price_huf' => (int) $x['price_huf'], 'duration_minutes' => (int) $x['duration_minutes']], $ctx['addons']),
            'business' => [
                'name' => $business?->getName(),
                'slug' => $business?->getSlug(),
                'address' => $business?->getAddress(),
                'city' => $business?->getCity(),
                'phone' => $business?->getPhone(),
                'email' => $business?->getEmail(),
            ],
            'payment' => [
                'required' => $a['payment_status'] !== 'not_required',
                'status' => $a['payment_status'],
                'amount_huf' => $a['payment_amount_huf'] === null ? null : (int) $a['payment_amount_huf'],
                'refunded_at' => $a['refunded_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($a['refunded_at'])),
                'refund_amount_huf' => $a['refund_amount_huf'] === null ? null : (int) $a['refund_amount_huf'],
            ],
            // Mit tehet még az ügyfél, és ha már nem, miért.
            'can_modify' => AppointmentPolicy::canBeModified($a, $business, $now),
            'can_cancel' => AppointmentPolicy::canBeCancelled($a, $business, $now),
            'policy' => [
                'deadline_hours' => $business?->getCancellationDeadlineHours() ?? 24,
                'deadline_at' => ApiDates::local(AppointmentPolicy::customerDeadlineAt($a, $business)),
                'deadline_passed' => AppointmentPolicy::isPastCustomerDeadline($a, $business, $now),
                'allow_reschedule' => $business === null || $business->isAllowCustomerReschedule(),
                'eligible_for_refund' => $this->eligibleForRefund($a, $business, $starts, $now),
                'refund_cutoff_hours' => $business?->getRefundCutoffHours() ?? 24,
                'refund_policy_text' => $business === null ? null : Deposits::refundPolicyText($business),
            ],
            'kind' => $kind,
        ];
    }

    /**
     * Visszatérítés csak akkor jár, ha ki lett fizetve ÉS a visszatérítési határidőn kívül vagyunk.
     *
     * @param array<string, mixed> $a
     */
    private function eligibleForRefund(array $a, ?Business $business, \DateTimeImmutable $starts, \DateTimeInterface $now): bool
    {
        if ($a['payment_status'] !== 'paid') {
            return false;
        }
        $cutoff = $business?->getRefundCutoffHours() ?? 24;
        // Carbon diffInHours(…, false): előjeles, a teljes órák száma.
        $hours = intdiv($starts->getTimestamp() - $now->getTimestamp(), 3600);

        return !($hours < $cutoff);
    }
}
