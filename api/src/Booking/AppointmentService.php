<?php

declare(strict_types=1);

namespace App\Booking;

use App\Business\BusinessAccess;
use App\Business\BusinessMapper;
use App\Dto\Request\AppointmentCreateRequest;
use App\Dto\Request\AppointmentStatusRequest;
use App\Entity\Business;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Offering\Rentals;
use App\Offering\ServiceRepository;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** Foglalások a vállalkozó felületén: lista, részletező, felvitel, státuszváltás, szabad időpontok. */
final class AppointmentService
{
    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly AppointmentMapper $mapper,
        private readonly AppointmentBooking $booking,
        private readonly Availability $availability,
        private readonly ServiceRepository $services,
        private readonly BusinessAccess $access,
        private readonly BusinessMapper $businessMapper,
        private readonly Plans $plans,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Szűrhető, lapozott lista a foglalások teljes történetében (táblázat nézet). A `page` 0-tól indul.
     *
     * @param array{status: ?string, staff_id: ?int, service_id: ?int, date_from: ?string, date_to: ?string, search: ?string} $filter
     *
     * @return array{appointments: array{content: list<array<string, mixed>>, page: array<string, int>}}
     */
    public function list(int $businessId, array $filter, int $page, int $size): array
    {
        $this->access->owned($businessId);
        $size = max(1, min(100, $size));
        $page = max(0, $page);

        $result = $this->appointments->search($businessId, [
            'status' => $filter['status'],
            'staff_id' => $filter['staff_id'] ?: null,
            'service_id' => $filter['service_id'] ?: null,
            'from' => $filter['date_from'] === null ? null : $filter['date_from'] . ' 00:00:00',
            'to_exclusive' => $filter['date_to'] === null ? null : (new \DateTimeImmutable($filter['date_to']))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
            'term' => $filter['search'] === null || $filter['search'] === '' ? null : '%' . $filter['search'] . '%',
        ], $size, $page * $size);

        return ['appointments' => [
            'content' => $this->mapper->mapAll($result['rows']),
            'page' => ['size' => $size, 'number' => $page, 'totalElements' => $result['total'], 'totalPages' => (int) ceil($result['total'] / $size)],
        ]];
    }

    /** @return array<string, mixed> */
    public function show(int $businessId, int $id): array
    {
        $business = $this->access->owned($businessId);

        return $this->detail($business, $this->find($businessId, $id));
    }

    /** @return array<string, mixed> */
    public function create(int $businessId, AppointmentCreateRequest $request): array
    {
        $this->access->owned($businessId);
        if ($request->date !== null && $request->date->format('Y-m-d') < $this->clock->now()->format('Y-m-d')) {
            throw ApiException::field('date', 'A dátum nem lehet múltbeli.');
        }
        if ($request->customerId === null) {
            if ($request->customerName === null || trim($request->customerName) === '') {
                throw ApiException::field('customer_name', 'A mező megadása kötelező.');
            }
            if ($request->customerEmail === null || trim($request->customerEmail) === '') {
                throw ApiException::field('customer_email', 'A mező megadása kötelező.');
            }
        }

        return $this->mapper->map($this->booking->createByBusiness($businessId, $request));
    }

    /** @return array{appointment: array<string, mixed>, refunded: bool} */
    public function updateStatus(int $businessId, int $id, AppointmentStatusRequest $request): array
    {
        $this->access->owned($businessId);
        $appointment = $this->find($businessId, $id);
        $refunded = $this->booking->changeStatus($appointment, (string) $request->status, $request->refund ?? true);

        return ['appointment' => $this->mapper->map($this->find($businessId, $id)), 'refunded' => $refunded];
    }

    /** A foglalás felviteléhez választható meglévő ügyfelek: akiknek már volt foglalása. Csomagtól független. @return list<array<string, mixed>> */
    public function customers(int $businessId): array
    {
        $this->access->owned($businessId);

        return array_map(
            static fn (array $c) => ['id' => (int) $c['id'], 'name' => $c['name'], 'email' => $c['email'], 'phone' => $c['phone']],
            $this->appointments->customersOfBusiness($businessId),
        );
    }

    /**
     * A teljes napi rács (foglalás felviteléhez), a foglalt sávokkal is (available: false) – ld. Availability::slotGrid.
     *
     * @return list<array{time: string, available: bool}>
     */
    public function availableSlots(int $businessId, int $serviceId, int $staffId, \DateTimeImmutable $date, ?int $durationMinutes): array
    {
        $this->access->owned($businessId);
        ['service' => $service, 'staff' => $staff] = $this->booking->resolveBookable($businessId, $serviceId, $staffId);
        $minutes = Rentals::resolveMinutes($service, $durationMinutes);

        return $this->availability->slotGrid($staff, $service, $date, Rentals::extraMinutes($service, $minutes));
    }

    /** @return array<string, mixed> */
    private function find(int $businessId, int $id): array
    {
        return $this->appointments->find($businessId, $id)
            ?? throw ApiException::notFound(sprintf('No query results for model [App\\Models\\Appointment] %d', $id));
    }

    /**
     * A részletező törzse.
     *
     * Átmeneti: a bizonylatok (`invoices`) és a számlázás állapota (`invoicing.ready`) a pénzügyi fázisban (5.) töltődik fel.
     *
     * @param array<string, mixed> $appointment
     *
     * @return array<string, mixed>
     */
    private function detail(Business $business, array $appointment): array
    {
        $service = $this->services->find((int) $business->getId(), (int) $appointment['service_id']);
        $mapped = $this->mapper->map($appointment, true);
        $mapped['invoices'] = [];

        // A "Fizetés" kártyához: ár, befizetve (online + helyszíni), hátralék és a befizetések listája.
        $lines = [];
        $online = $appointment['payment_status'] === 'paid' ? (int) ($appointment['payment_amount_huf'] ?? 0) : 0;
        if ($online > 0) {
            $lines[] = ['source' => 'online', 'method' => 'online', 'amount_huf' => $online, 'paid_at' => self::local($appointment['paid_at'])];
        }
        $recorded = 0;
        foreach ($this->appointments->incomePayments((int) $appointment['id']) as $p) {
            $recorded += (int) $p['amount_huf'];
            $lines[] = ['source' => 'register', 'method' => $p['method'], 'amount_huf' => (int) $p['amount_huf'], 'paid_at' => self::local($p['paid_at'])];
        }
        // A helyszínen fizetendő ár: bérletesnél csak a kiegészítők, egyébként a teljes ár.
        $payable = $appointment['customer_pass_id'] !== null ? (int) $appointment['addons_price_huf'] : (int) ($appointment['total_price_huf'] ?? 0);

        // Előleg: a szolgáltatás felülírása, különben a vállalkozás beállítása (kikapcsolt online fizetésnél "none").
        $depositType = !$this->businessMapper->onlinePaymentsEnabled($business) ? 'none'
            : ($service !== null && $service['deposit_type'] !== null ? $service['deposit_type'] : $business->getDepositType());
        $depositPercentage = $service !== null && $service['deposit_type'] !== null ? $service['deposit_percentage'] : $business->getDepositPercentage();

        $invoice = $this->db->fetchAssociative('SELECT invoice_mode, document_type FROM businesses WHERE id = ?', [$business->getId()]) ?: [];

        return [
            'appointment' => $mapped,
            'payment' => [
                'total_huf' => $payable,
                'paid_huf' => $online + $recorded,
                'due_huf' => max(0, $payable - $online - $recorded),
                'covered_by_pass' => $appointment['customer_pass_id'] !== null,
                'deposit_type' => $depositType,
                'deposit_percentage' => $depositPercentage === null ? null : (int) $depositPercentage,
                'has_register' => $this->plans->hasFeature((int) $business->getId(), 'register'),
                'payments' => $lines,
            ],
            'invoicing' => [
                'ready' => false,
                'remaining_huf' => 0,
                'document_type' => $invoice['document_type'] ?? 'invoice',
                'mode' => ($invoice['invoice_mode'] ?? '') === '' ? 'auto' : $invoice['invoice_mode'],
            ],
            // Az ügyfél foglaláskezelő linkje – a tulajdonos továbbküldheti.
            'manage_token' => $appointment['manage_token'],
        ];
    }

    private static function local(mixed $value): ?string
    {
        return $value === null ? null : ApiDates::local(new \DateTimeImmutable((string) $value));
    }
}
