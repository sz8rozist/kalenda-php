<?php

declare(strict_types=1);

namespace App\Passes;

use App\Booking\AppointmentRepository;
use App\Booking\AppointmentStatusChanged;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Bérlet / utalvány beváltása foglaláskor. Online csak teljes fedezetet engedünk: a rész-beváltás (utalvány + kártya vegyesen)
 * a fizetési folyamatot bonyolítaná el aránytalanul.
 */
final class PassRedemption implements EventSubscriberInterface
{
    public function __construct(
        private readonly PassRepository $passes,
        private readonly AppointmentRepository $appointments,
        private readonly ClockInterface $clock,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [AppointmentStatusChanged::class => 'onStatusChanged'];
    }

    /** A kód (kis-/nagybetű és szóköz nélkül) a vállalkozás bérletei / utalványai között. @return array{pass: array<string, mixed>, type: array<string, mixed>}|null */
    public function find(int $businessId, string $code, bool $forUpdate = false): ?array
    {
        $normalized = strtoupper(trim($code));
        $pass = $forUpdate ? $this->passes->findByCodeForUpdate($businessId, $normalized) : $this->passes->findByCode($businessId, $normalized);

        return $pass === null ? null : $this->withType($pass);
    }

    /** @return array{pass: array<string, mixed>, type: array<string, mixed>}|null */
    public function findById(int $passId): ?array
    {
        $pass = $this->passes->findById($passId);

        return $pass === null ? null : $this->withType($pass);
    }

    /** @param array<string, mixed> $pass */
    public function isExpired(array $pass): bool
    {
        return $pass['expires_at'] !== null && new \DateTimeImmutable($pass['expires_at']) < $this->clock->now();
    }

    /**
     * Fedezi-e az adott szolgáltatás EGY alkalmát.
     *
     * @param array{pass: array<string, mixed>, type: array<string, mixed>} $loaded
     * @param array<string, mixed>                                          $service
     */
    public function coversService(array $loaded, array $service): bool
    {
        $pass = $loaded['pass'];
        if ($pass['payment_status'] !== 'paid' || $this->isExpired($pass)) {
            return false;
        }
        if ($loaded['type']['kind'] === 'pass') {
            $typeService = $loaded['type']['service_id'];

            return ($typeService === null || (int) $typeService === (int) $service['id']) && (int) ($pass['sessions_remaining'] ?? 0) >= 1;
        }

        // Utalvány: a teljes ár beleférjen a keretbe.
        return (int) ($pass['balance_huf'] ?? 0) >= (int) ($service['price_huf'] ?? 0);
    }

    /**
     * A nem fedezés oka a vendégnek (null = fedezi).
     *
     * @param array{pass: array<string, mixed>, type: array<string, mixed>}|null $loaded
     * @param array<string, mixed>                                               $service
     */
    public function invalidReason(?array $loaded, array $service): ?string
    {
        if ($loaded === null) {
            return 'Nem található ilyen kód.';
        }
        if ($loaded['pass']['payment_status'] !== 'paid') {
            return 'Ez a bérlet még nincs kifizetve.';
        }
        if ($this->isExpired($loaded['pass'])) {
            return 'Ez a bérlet/utalvány lejárt (' . (new \DateTimeImmutable($loaded['pass']['expires_at']))->format('Y. m. d.') . ').';
        }
        if (!$this->coversService($loaded, $service)) {
            if ($loaded['type']['kind'] === 'pass') {
                return (int) ($loaded['pass']['sessions_remaining'] ?? 0) < 1
                    ? 'Ezen a bérleten már nincs felhasználható alkalom.'
                    : 'Ez a bérlet másik szolgáltatásra szól (' . ($this->passes->serviceName((int) $loaded['type']['service_id']) ?? '–') . ').';
            }

            return 'Az utalvány egyenlege (' . number_format((int) ($loaded['pass']['balance_huf'] ?? 0), 0, '', ' ') . ' Ft) nem fedezi ezt a szolgáltatást.';
        }

        return null;
    }

    /**
     * Keret levonása foglaláskor (a hívó tranzakciójában).
     *
     * @param array{pass: array<string, mixed>, type: array<string, mixed>} $loaded
     * @param array<string, mixed>                                          $service
     */
    public function consume(array $loaded, array $service): void
    {
        $pass = $loaded['pass'];
        $values = $loaded['type']['kind'] === 'pass'
            ? ['sessions_remaining' => (int) ($pass['sessions_remaining'] ?? 0) - 1]
            : ['balance_huf' => max(0, (int) ($pass['balance_huf'] ?? 0) - (int) ($service['price_huf'] ?? 0))];
        $this->passes->updatePass((int) $pass['id'], $values, $this->stamp());
    }

    /** AppointmentObserver: bérlettel / utalvánnyal fedezett foglalás lemondása → a keret visszajár (no-shownál nem – az elveszett alkalom). */
    public function onStatusChanged(AppointmentStatusChanged $event): void
    {
        if ($event->newStatus !== 'cancelled') {
            return;
        }
        $appointment = $this->appointments->findById($event->appointmentId);
        if ($appointment === null || ($appointment['customer_pass_id'] ?? null) === null) {
            return;
        }
        $loaded = $this->findById((int) $appointment['customer_pass_id']);
        $service = $this->passes->serviceRow((int) $appointment['service_id']);
        if ($loaded === null || $service === null) {
            return;
        }
        $pass = $loaded['pass'];
        $values = $loaded['type']['kind'] === 'pass'
            ? ['sessions_remaining' => (int) ($pass['sessions_remaining'] ?? 0) + 1]
            : ['balance_huf' => (int) ($pass['balance_huf'] ?? 0) + max(0, (int) ($service['price_huf'] ?? 0))];
        $this->passes->updatePass((int) $pass['id'], $values, $this->stamp());
    }

    /**
     * @param array<string, mixed> $pass
     *
     * @return array{pass: array<string, mixed>, type: array<string, mixed>}|null
     */
    private function withType(array $pass): ?array
    {
        $type = $this->passes->typeById((int) $pass['pass_type_id']);

        return $type === null ? null : ['pass' => $pass, 'type' => $type];
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
