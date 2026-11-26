<?php

declare(strict_types=1);

namespace App\Inventory;

use App\Booking\AppointmentRepository;
use App\Booking\AppointmentStatusChanged;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Anyagfogyás: a megtartott (completed) foglalás a szolgáltatás receptje szerint csökkenti a készletet. A „nyitott” (megkezdett)
 * kiszerelés törtrésze külön követett (`open_fraction`), így pl. 0,3 db fogyás nem kerekedik fel. Foglalásonként egyszer fut.
 */
final class MaterialUsage implements EventSubscriberInterface
{
    /** Csak friss foglalásokra – a későbbi bekapcsolás ne írjon jóvá visszamenőleg. */
    public const SWEEP_WINDOW_DAYS = 2;

    public function __construct(
        private readonly InventoryRepository $repo,
        private readonly AppointmentRepository $appointments,
        private readonly Plans $plans,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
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
            $this->consumeFor($appointment);
        }
    }

    /** @param array<string, mixed> $appointment */
    public function consumeFor(array $appointment): bool
    {
        $businessId = (int) $appointment['business_id'];
        if ($appointment['status'] !== 'completed' || $appointment['materials_consumed_at'] !== null || !$this->plans->hasFeature($businessId, 'inventory')) {
            return false;
        }

        return $this->db->transactional(function () use ($appointment, $businessId): bool {
            $stamp = $this->clock->now()->format('Y-m-d H:i:s');
            if ($this->repo->claimMaterialsConsumption((int) $appointment['id'], $stamp) === 0) {
                return false;
            }
            foreach ($this->repo->recipe((int) $appointment['service_id']) as $material) {
                $product = $this->repo->findProduct($businessId, (int) $material['product_id'], true);
                if ($product === null) {
                    continue;
                }
                $units = ServiceRecipes::units($material);
                $this->consumeUnits($product, $units);
                $this->repo->insertConsumption([
                    'business_id' => $businessId, 'appointment_id' => $appointment['id'], 'product_id' => $material['product_id'],
                    'units' => round($units, 4), 'cost_huf' => ServiceRecipes::cost($material), 'consumed_at' => $appointment['ends_at'],
                ], $stamp);
            }

            return true;
        });
    }

    /** Az ütemező hívja a tömeges lezárás után. */
    public function consumePending(): int
    {
        $since = $this->clock->now()->modify('-' . self::SWEEP_WINDOW_DAYS . ' days')->format('Y-m-d H:i:s');
        $count = 0;
        foreach ($this->repo->pendingConsumptionIds($since) as $id) {
            $appointment = $this->appointments->findById($id);
            if ($appointment !== null && $this->consumeFor($appointment)) {
                ++$count;
            }
        }

        return $count;
    }

    /** @param array<string, mixed> $product */
    private function consumeUnits(array $product, float $units): void
    {
        $total = (float) $product['open_fraction'] + $units;
        $whole = (int) floor($total + 1e-9);
        $this->repo->updateProduct((int) $product['id'], [
            'open_fraction' => round($total - $whole, 4),
            'stock_quantity' => max(0, (int) $product['stock_quantity'] - $whole),
        ], $this->clock->now()->format('Y-m-d H:i:s'));
    }
}
