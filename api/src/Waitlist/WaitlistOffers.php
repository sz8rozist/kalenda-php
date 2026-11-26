<?php

declare(strict_types=1);

namespace App\Waitlist;

use App\Booking\AppointmentRepository;
use App\Booking\AppointmentStatusChanged;
use App\Booking\Availability;
use App\Mail\EmailFormat;
use App\Offering\ServiceRepository;
use App\Staff\StaffRepository;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Várólista-automatika (a Laravel WaitlistService). Lemondáskor a felszabadult időpontot NEM szórjuk szét mindenkinek, hanem
 * sorban ajánljuk fel: a legrégebb óta várakozó kap egy e-mailt, és OFFER_HOURS órán át az övé az elsőbbség. Ha addig nem foglal,
 * az ütemező lejáratja az ajánlatát, és – ha az időpont még szabad – a következőnek megy tovább (`expireStaleOffers`).
 */
final class WaitlistOffers implements EventSubscriberInterface
{
    /** Ennyi órán át exkluzív egy ajánlat, mielőtt továbbmegy a következőnek. */
    public const OFFER_HOURS = 2;

    public function __construct(
        private readonly WaitlistRepository $waitlist,
        private readonly AppointmentRepository $appointments,
        private readonly StaffRepository $staff,
        private readonly ServiceRepository $services,
        private readonly Availability $availability,
        private readonly Plans $plans,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.name%')] private readonly string $appName,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%app.mail_from_address%')] private readonly string $fromAddress,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [AppointmentStatusChanged::class => 'onStatusChanged'];
    }

    /** AppointmentObserver: lemondott foglalás → a várólista következő várakozója kapja. */
    public function onStatusChanged(AppointmentStatusChanged $event): void
    {
        if ($event->newStatus !== 'cancelled') {
            return;
        }
        $appointment = $this->appointments->findById($event->appointmentId);
        if ($appointment !== null) {
            $this->offerFreedSlot($appointment);
        }
    }

    /**
     * A lemondott foglalás időpontjának felajánlása.
     *
     * @param array<string, mixed> $cancelled
     */
    public function offerFreedSlot(array $cancelled): void
    {
        $startsAt = new \DateTimeImmutable($cancelled['starts_at']);
        // Múltbeli időpontot nincs értelme felajánlani.
        if ($startsAt <= $this->clock->now()) {
            return;
        }
        $this->offerSlot((int) $cancelled['business_id'], (int) $cancelled['service_id'], (int) $cancelled['staff_id'], $startsAt);
    }

    /** Lejárt ajánlatok továbbadása a sorban következőnek (az ütemező hívja, 15 percenként). */
    public function expireStaleOffers(): void
    {
        $now = $this->clock->now();
        foreach ($this->waitlist->staleOffers($now->format('Y-m-d H:i:s')) as $entry) {
            $this->waitlist->update((int) $entry['id'], ['status' => 'expired'], $now->format('Y-m-d H:i:s'));
            // Ha a felajánlott időpont MÉG MINDIG szabad, a következő várakozó kapja.
            if ($entry['offered_starts_at'] !== null && new \DateTimeImmutable($entry['offered_starts_at']) > $now) {
                $this->offerSlot((int) $entry['business_id'], (int) $entry['service_id'], $entry['staff_id'] === null ? null : (int) $entry['staff_id'], new \DateTimeImmutable($entry['offered_starts_at']));
            }
        }
    }

    private function offerSlot(int $businessId, int $serviceId, ?int $staffId, \DateTimeImmutable $startsAt): void
    {
        // Csomag nélkül nincs automatikus ajánlat (a feliratkozást a felület el is rejti).
        if (!$this->plans->hasFeature($businessId, 'waitlist')) {
            return;
        }
        // Tényleg szabad még? (Ha a lemondás oka épp egy szabadság volt, itt akad el.)
        if ($staffId !== null && !$this->slotIsAvailable($businessId, $staffId, $serviceId, $startsAt)) {
            return;
        }
        $entry = $this->waitlist->findNextWaiting($businessId, $serviceId, $staffId, $startsAt->format('Y-m-d'));
        if ($entry === null) {
            return;
        }

        $now = $this->clock->now();
        $this->waitlist->update((int) $entry['id'], [
            'status' => 'notified',
            'notified_at' => $now->format('Y-m-d H:i:s'),
            'offered_starts_at' => $startsAt->format('Y-m-d H:i:s'),
            'offer_expires_at' => $now->modify('+' . self::OFFER_HOURS . ' hours')->format('Y-m-d H:i:s'),
        ], $now->format('Y-m-d H:i:s'));

        $this->sendNotification($this->waitlist->findById((int) $entry['id']) ?? $entry);
    }

    /**
     * A "felszabadult egy időpont" levél kiküldése. Igaz, ha ment ki levél (a hibát naplózzuk, nem dobjuk tovább).
     *
     * @param array<string, mixed> $entry
     */
    public function sendNotification(array $entry): bool
    {
        try {
            $business = $this->db->fetchAssociative('SELECT name, slug FROM businesses WHERE id = ?', [$entry['business_id']]) ?: ['name' => '', 'slug' => ''];
            $service = $this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$entry['service_id']]);
            $staffName = $entry['staff_id'] === null ? null : ($this->db->fetchOne('SELECT name FROM staff WHERE id = ?', [$entry['staff_id']]) ?: null);
            $front = rtrim($this->frontendUrl, '/');

            $email = (new TemplatedEmail())
                ->from(new Address($this->fromAddress, $this->appName))
                ->to((string) $entry['customer_email'])
                ->subject('Felszabadult egy időpont – ' . $business['name'])
                ->htmlTemplate('emails/waitlist-notification.html.twig')
                ->context([
                    'customerName' => $entry['customer_name'],
                    'businessName' => $business['name'],
                    'serviceName' => $service === false ? '' : $service,
                    'staffName' => $staffName,
                    'offeredStartsAt' => $entry['offered_starts_at'] === null ? null : EmailFormat::dateTimeWithDay(new \DateTimeImmutable($entry['offered_starts_at'])),
                    'preferredDate' => $entry['preferred_date'] === null ? null : (new \DateTimeImmutable($entry['preferred_date']))->format('Y. m. d.'),
                    'offerExpiresAt' => $entry['offer_expires_at'] === null ? null : (new \DateTimeImmutable($entry['offer_expires_at']))->format('H:i'),
                    'bookingUrl' => $front . '/booking/' . rawurlencode((string) $business['slug']),
                    'removeUrl' => $front . '/booking/waitlist/remove/' . rawurlencode((string) $entry['token']),
                    'year' => (int) $this->clock->now()->format('Y'),
                ]);
            $this->mailer->send($email);

            return true;
        } catch (\Throwable $e) {
            $this->logger->warning('Várólista-értesítő küldése sikertelen (bejegyzés: {id})', ['id' => $entry['id'], 'exception' => $e]);

            return false;
        }
    }

    private function slotIsAvailable(int $businessId, int $staffId, int $serviceId, \DateTimeImmutable $startsAt): bool
    {
        $staff = $this->staff->find($businessId, $staffId);
        $service = $this->services->find($businessId, $serviceId);
        if ($staff === null || $service === null) {
            return false;
        }

        return in_array($startsAt->format('H:i'), $this->availability->availableSlots($staff, $service, $startsAt->setTime(0, 0)), true);
    }
}
