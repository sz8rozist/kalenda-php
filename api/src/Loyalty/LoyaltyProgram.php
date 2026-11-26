<?php

declare(strict_types=1);

namespace App\Loyalty;

use App\Activity\ActivityLogger;
use App\Booking\AppointmentRepository;
use App\Booking\AppointmentStatusChanged;
use App\Http\ApiException;
use App\Mail\EmailFormat;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Hűségprogram: pontjóváírás a megtartott foglalás után, beváltás kedvezményre, kézi korrekció. Jóváírás: a státusz-kezelő
 * („completed”) és – az ütemező fázisában – a tömeges lezárás után az `awardPending()`.
 */
final class LoyaltyProgram implements EventSubscriberInterface
{
    /** Csak friss foglalásokra – a későbbi bekapcsolás ne írjon jóvá visszamenőleg. */
    public const SWEEP_WINDOW_DAYS = 2;

    public function __construct(
        private readonly LoyaltyRepository $loyalty,
        private readonly AppointmentRepository $appointments,
        private readonly Plans $plans,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly ActivityLogger $activity,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [AppointmentStatusChanged::class => 'onStatusChanged'];
    }

    public function onStatusChanged(AppointmentStatusChanged $event): void
    {
        if ($event->newStatus !== 'completed') {
            return;
        }
        $appointment = $this->appointments->findById($event->appointmentId);
        if ($appointment !== null) {
            $this->awardFor($appointment);
        }
    }

    public function isActive(int $businessId): bool
    {
        return (bool) ($this->loyalty->settings($businessId)['loyalty_enabled'] ?? false) && $this->plans->hasFeature($businessId, 'loyalty');
    }

    /** Ennyi pont jár egy adott összegű foglalásért. */
    public static function pointsFor(int $pointsPer1000, int $amountHuf): int
    {
        return intdiv(max(0, $amountHuf), 1000) * $pointsPer1000;
    }

    /** @param array<string, mixed> $appointment */
    public function awardFor(array $appointment): bool
    {
        if ($appointment['status'] !== 'completed' || $appointment['loyalty_awarded_at'] !== null || $appointment['customer_id'] === null) {
            return false;
        }
        $businessId = (int) $appointment['business_id'];
        if (!$this->isActive($businessId)) {
            return false;
        }

        // Bérlettel fedezett alkalomért nem jár pont – a bérlet már kedvezményes.
        $points = $appointment['customer_pass_id'] !== null ? 0
            : self::pointsFor((int) $this->loyalty->settings($businessId)['loyalty_points_per_1000_huf'], (int) ($appointment['total_price_huf'] ?? 0));

        // Atomikus „lefoglalás”: egy foglalásért csak egyszer jár pont.
        $stamp = $this->stamp();
        if ($this->loyalty->claimAward((int) $appointment['id'], $stamp) === 0 || $points <= 0) {
            return false;
        }
        $this->loyalty->insert($businessId, (int) $appointment['customer_id'], $points, 'earn', (int) $appointment['id'],
            $this->loyalty->serviceName((int) $appointment['service_id']), null, $stamp);

        return true;
    }

    /** Az ütemező hívja a tömeges lezárás után. */
    public function awardPending(): int
    {
        $since = $this->clock->now()->modify('-' . self::SWEEP_WINDOW_DAYS . ' days')->format('Y-m-d H:i:s');
        $count = 0;
        foreach ($this->loyalty->pendingAwardIds($since) as $id) {
            $appointment = $this->appointments->findById($id);
            if ($appointment !== null && $this->awardFor($appointment)) {
                ++$count;
            }
        }

        return $count;
    }

    /** Beváltás: a jutalom-küszöbnyi pontot levonja, és a kedvezmény összegét adja vissza. */
    public function redeem(int $businessId, int $customerId, ?int $userId): int
    {
        return $this->db->transactional(function () use ($businessId, $customerId, $userId): int {
            $settings = $this->loyalty->settings($businessId);
            $cost = (int) $settings['loyalty_reward_points'];
            $value = (int) $settings['loyalty_reward_value_huf'];

            $this->loyalty->lockForCustomer($businessId, $customerId);
            if ($this->loyalty->balance($businessId, $customerId) < $cost) {
                throw ApiException::field('loyalty', "A beváltáshoz {$cost} pont kell.");
            }
            $this->loyalty->insert($businessId, $customerId, -$cost, 'redeem', null, EmailFormat::number($value) . ' Ft kedvezmény', $userId, $this->stamp());
            $this->activity->record($businessId, 'created', 'LoyaltyTransaction', null, 'Hűségpont beváltás (ügyfél #' . $customerId . ')', ['points' => ['new' => -$cost], 'reason' => ['new' => 'redeem']]);

            return $value;
        });
    }

    public function adjust(int $businessId, int $customerId, int $points, string $note, ?int $userId): void
    {
        $this->db->transactional(function () use ($businessId, $customerId, $points, $note, $userId): void {
            $this->loyalty->lockForCustomer($businessId, $customerId);
            if ($points < 0 && $this->loyalty->balance($businessId, $customerId) + $points < 0) {
                throw ApiException::field('loyalty', 'Az egyenleg nem mehet mínuszba.');
            }
            $this->loyalty->insert($businessId, $customerId, $points, 'adjust', null, $note, $userId, $this->stamp());
            $this->activity->record($businessId, 'created', 'LoyaltyTransaction', null, 'Hűségpont korrekció (ügyfél #' . $customerId . ')', ['points' => ['new' => $points], 'reason' => ['new' => 'adjust'], 'note' => ['new' => $note]]);
        });
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
