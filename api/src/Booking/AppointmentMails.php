<?php

declare(strict_types=1);

namespace App\Booking;

use App\Business\BusinessNotifications;
use App\Mail\EmailFormat;
use App\Push\PushNotifier;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * A foglalásokról küldött levelek (a Laravel App\Mail\Appointment* és a Send*Notification jobok). A Laravel ezeket
 * sorba tett jobként küldte – itt a kérésben mennek, de egy sikertelen levél sosem akasztja meg a műveletet (csak
 * naplózódik). Az emlékeztető levelet az ütemező fázis adja hozzá; a csoportos / bérlés sablonok a saját fázisukban.
 */
final class AppointmentMails
{
    public function __construct(
        private readonly AppointmentContextLoader $loader,
        private readonly MailerInterface $mailer,
        private readonly CalendarInvites $invites,
        private readonly BusinessNotifications $notifications,
        private readonly PushNotifier $push,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.name%')] private readonly string $appName,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%app.mail_from_address%')] private readonly string $fromAddress,
    ) {
    }

    /**
     * A foglalás fajtája: ehhez igazodik a levél szövege és tárgya (egyéni időpont, csoportos alkalom, pálya- / terembérlés).
     *
     * @param array<string, mixed> $ctx
     */
    private static function kind(array $ctx): string
    {
        if ($ctx['appointment']['group_session_id'] !== null) {
            return 'group';
        }

        return ($ctx['service']['is_rental'] ?? 0) ? 'rental' : 'single';
    }

    /**
     * A tárgy a foglalás fajtája szerint.
     *
     * @param array<string, mixed> $ctx
     */
    private static function pick(array $ctx, string $single, string $group, string $rental): string
    {
        return match (self::kind($ctx)) {
            'group' => $group,
            'rental' => $rental,
            default => $single,
        };
    }

    /** @param array<string, mixed> $ctx */
    private static function businessSubject(array $ctx): string
    {
        $who = $ctx['customer']['name'] ?? '';

        return self::pick($ctx, 'Új foglalás érkezett – ' . $who, 'Új jelentkezés csoportos alkalomra – ' . $who, 'Új pálya- / terembérlés – ' . $who);
    }

    /**
     * SendAppointmentConfirmation: visszaigazolás az ügyfélnek (.ics-szel), és ha kell, értesítő a vállalkozásnak.
     *
     * @param array<string, mixed> $appointment
     */
    public function sendConfirmation(array $appointment, bool $notifyBusiness): void
    {
        $ctx = $this->loader->load($appointment);
        if (self::hasEmail($ctx['customer'])) {
            $service = (string) $ctx['service']['name'];
            $this->send('appointment-confirmation', $ctx, (string) $ctx['customer']['email'], self::pick(
                $ctx,
                'Foglalás visszaigazolása – ' . $service,
                'Jelentkezés visszaigazolása – ' . $service,
                'Bérlés visszaigazolása – ' . $service . (($ctx['staff']['name'] ?? '') !== '' ? ' (' . $ctx['staff']['name'] . ')' : ''),
            ), $this->variables($ctx), true);
        }
        if ($notifyBusiness && $ctx['business'] !== null) {
            // Harang az alkalmazásban – az e-mail-címtől függetlenül; online fizetésnél a fizetés után érkezik (itt hívódik).
            $paid = $appointment['payment_status'] === 'paid' ? ' (online kifizetve)' : '';
            $this->notifications->notify((int) $appointment['business_id'], 'appointment_created', $this->subjectLine($ctx, 'Új foglalás') . $paid, $this->appointmentUrl($appointment));
            $this->pushToBusiness($ctx, 'appointment_created', 'Új foglalás');
            if (($ctx['business']['email'] ?? '') !== '') {
                $this->send('business-appointment-notification', $ctx, (string) $ctx['business']['email'], self::businessSubject($ctx), $this->variables($ctx), false);
            }
        }
    }

    /**
     * Értesítő a vállalkozásnak (pl. az ügyfél áthelyezte a foglalását).
     *
     * @param array<string, mixed> $appointment
     */
    public function sendBusinessNotification(array $appointment): void
    {
        $ctx = $this->loader->load($appointment);
        $this->notifications->notify((int) $appointment['business_id'], 'appointment_rescheduled', $this->subjectLine($ctx, 'Áthelyezett foglalás'), $this->appointmentUrl($appointment));
        $this->pushToBusiness($ctx, 'appointment_rescheduled', 'Áthelyezett foglalás');
        if (($ctx['business']['email'] ?? '') !== '') {
            $this->send('business-appointment-notification', $ctx, (string) $ctx['business']['email'], self::businessSubject($ctx), $this->variables($ctx), false);
        }
    }

    /**
     * Alkalmazáson belüli értesítés a vállalkozásnak (a harangba): az ügyfél lemondta a foglalását.
     *
     * @param array<string, mixed> $appointment
     */
    public function notifyCancelledByCustomer(array $appointment): void
    {
        $ctx = $this->loader->load($appointment);
        $this->notifications->notify((int) $appointment['business_id'], 'appointment_cancelled', $this->subjectLine($ctx, 'Lemondott foglalás'), $this->appointmentUrl($appointment));
        $this->pushToBusiness($ctx, 'appointment_cancelled', 'Lemondott foglalás');
    }

    /**
     * Push a vállalkozónak és az érintett munkatársnak (a harang mellé); a data az app navigációjához kell.
     *
     * @param array<string, mixed> $ctx
     */
    private function pushToBusiness(array $ctx, string $type, string $title): void
    {
        $users = array_values(array_filter([$ctx['business']['user_id'] ?? null, $ctx['staff']['user_id'] ?? null], static fn ($id) => $id !== null));
        $who = $ctx['customer']['name'] ?? 'vendég';
        $body = ($ctx['service']['name'] ?? '') . ' – ' . EmailFormat::dateTimeWithDay(new \DateTimeImmutable($ctx['appointment']['starts_at']));
        $this->push->toUsers($users, $title, $who . ' – ' . $body, [
            'type' => $type, 'appointment_id' => (string) $ctx['appointment']['id'], 'business_id' => (string) $ctx['appointment']['business_id'],
        ]);
    }

    /**
     * SendAppointmentApprovedNotification: a vállalkozás megerősítette a foglalást.
     *
     * @param array<string, mixed> $appointment
     */
    public function sendApproved(array $appointment): void
    {
        $ctx = $this->loader->load($appointment);
        if (self::hasEmail($ctx['customer'])) {
            $service = (string) $ctx['service']['name'];
            $this->send('appointment-approved', $ctx, (string) $ctx['customer']['email'], self::pick(
                $ctx,
                'Foglalásod megerősítésre került – ' . $service,
                'Jelentkezésed megerősítésre került – ' . $service,
                'Bérlésed megerősítésre került – ' . $service,
            ), $this->variables($ctx), true);
        }
    }

    /**
     * SendRescheduleNotification: a régi időpontot külön kapja, mert a foglaláson már az új áll. Az .ics UID-je
     * azonos, SEQUENCE-e nagyobb → a kliens frissít.
     *
     * @param array<string, mixed> $appointment
     */
    public function sendRescheduled(array $appointment, \DateTimeInterface $oldStartsAt): void
    {
        $ctx = $this->loader->load($appointment);
        if (self::hasEmail($ctx['customer'])) {
            $this->send('appointment-rescheduled', $ctx, (string) $ctx['customer']['email'], 'Foglalásod áthelyezve – ' . $ctx['service']['name'], $this->variables($ctx) + ['oldStartsAt' => EmailFormat::dateTimeWithDay($oldStartsAt)], true);
        }
    }

    /**
     * SendCancellationNotification / AppointmentCancelled. Igaz, ha ment ki levél.
     *
     * @param array<string, mixed> $appointment
     */
    public function sendCancelled(array $appointment): bool
    {
        $ctx = $this->loader->load($appointment);
        // Ügyfél / e-mail nélküli foglalásnál (pl. telefonos felvitel) nincs kinek.
        if (!self::hasEmail($ctx['customer'])) {
            return false;
        }

        $service = (string) ($ctx['service']['name'] ?? '');

        return $this->send('appointment-cancelled', $ctx, (string) $ctx['customer']['email'], self::pick(
            $ctx,
            'Foglalás lemondva – ' . $service,
            'Jelentkezés lemondva – ' . $service,
            'Bérlés lemondva – ' . $service,
        ), $this->variables($ctx), false);
    }

    /**
     * A levelekben szereplő linkek.
     *
     * @param array<string, mixed> $ctx
     *
     * @return array<string, string>
     */
    private function links(array $ctx): array
    {
        $a = $ctx['appointment'];
        $front = rtrim($this->frontendUrl, '/');

        return [
            'googleCalendarUrl' => $this->invites->googleCalendarUrl($ctx),
            'icsUrl' => $this->invites->icsUrl($a),
            'manageUrl' => $front . '/booking/manage/' . rawurlencode((string) $a['manage_token']),
            'cancelUrl' => $front . '/booking/cancel/' . rawurlencode((string) $a['cancel_token']),
            'accountUrl' => $front . '/fiokom/belepes',
        ];
    }

    /**
     * A foglalás levélsablonjainak közös változói.
     *
     * @param array<string, mixed> $ctx
     *
     * @return array<string, mixed>
     */
    private function variables(array $ctx): array
    {
        $a = $ctx['appointment'];
        $starts = new \DateTimeImmutable($a['starts_at']);
        $ends = new \DateTimeImmutable($a['ends_at']);
        $amount = $a['payment_amount_huf'] === null ? null : (int) $a['payment_amount_huf'];
        $total = $a['total_price_huf'] === null ? null : (int) $a['total_price_huf'];
        $paid = $a['payment_status'] === 'paid';

        return [
            'customerName' => $ctx['customer']['name'] ?? null,
            'customerEmail' => $ctx['customer']['email'] ?? null,
            'customerPhone' => $ctx['customer']['phone'] ?? null,
            'serviceName' => $ctx['service']['name'] ?? '',
            'staffName' => $ctx['staff']['name'] ?? '',
            'businessName' => $ctx['business']['name'] ?? '',
            'businessAddress' => $ctx['business']['address'] ?? '',
            'startsAt' => EmailFormat::dateTime($starts),
            'startsAtDay' => EmailFormat::dateTimeWithDay($starts),
            'durationMinutes' => (int) round(($ends->getTimestamp() - $starts->getTimestamp()) / 60),
            'notes' => $a['notes'],
            'addons' => array_map(static fn (array $x) => ['name' => $x['name'], 'price' => EmailFormat::number((int) $x['price_huf'])], $ctx['addons']),
            'links' => $this->links($ctx),
            // A fajta-specifikus szövegekhez: időtartam-szöveg, idősáv, végösszeg, a csoportos alkalom megjegyzése.
            'kind' => self::kind($ctx),
            'durationText' => self::durationText((int) round(($ends->getTimestamp() - $starts->getTimestamp()) / 60)),
            'timeRange' => $starts->format('H:i') . '–' . $ends->format('H:i'),
            'price' => $total !== null && $total > 0 ? EmailFormat::number($total) : null,
            'groupNotes' => $a['group_session_id'] === null ? null : ($this->loader->groupNotes((int) $a['group_session_id'])),
            // Az online fizetés állapota a levelekhez; online fizetés nélkül (not_required) a sablon semmit nem jelenít meg.
            'paymentStatus' => $a['payment_status'],
            'paymentAmount' => $amount !== null && $amount > 0 ? EmailFormat::number($amount) : null,
            'paymentRemaining' => $paid && $amount !== null && $total !== null && $total > $amount ? EmailFormat::number($total - $amount) : null,
        ];
    }

    /**
     * "Új foglalás – Kovács Anna, Hajvágás, 2026. 11. 02. (hétfő) 10:00" – az alkalmazáson belüli értesítés szövege.
     *
     * @param array<string, mixed> $ctx
     */
    private function subjectLine(array $ctx, string $prefix): string
    {
        return sprintf('%s – %s, %s, %s', $prefix, $ctx['customer']['name'] ?? 'vendég', $ctx['service']['name'] ?? '', EmailFormat::dateTimeWithDay(new \DateTimeImmutable($ctx['appointment']['starts_at'])));
    }

    /** @param array<string, mixed> $appointment */
    private function appointmentUrl(array $appointment): string
    {
        return '/business/' . $appointment['business_id'] . '/appointments/' . $appointment['id'];
    }

    private static function durationText(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;
        $h = $hours > 0 ? $hours . ' óra' : '';
        $m = $rest > 0 ? $rest . ' perc' : '';

        return trim($h . ($h === '' || $m === '' ? '' : ' ') . $m);
    }

    /** @param array<string, mixed>|null $customer */
    private static function hasEmail(?array $customer): bool
    {
        return $customer !== null && trim((string) ($customer['email'] ?? '')) !== '';
    }

    /**
     * @param array<string, mixed> $ctx
     * @param array<string, mixed> $variables
     */
    private function send(string $template, array $ctx, string $to, string $subject, array $variables, bool $withInvite): bool
    {
        try {
            $email = (new TemplatedEmail())
                ->from(new Address($this->fromAddress, $this->appName))
                ->to($to)
                ->subject($subject)
                ->htmlTemplate('emails/' . $template . '.html.twig')
                ->context($variables);
            if ($withInvite) {
                $email->attach($this->invites->generate($ctx), 'idopont.ics', 'text/calendar; charset=utf-8; method=PUBLISH');
            }
            $this->mailer->send($email);

            return true;
        } catch (\Throwable $e) {
            $this->logger->warning('Nem sikerült a(z) {template} levelet elküldeni (foglalás: {id})', ['template' => $template, 'id' => $ctx['appointment']['id'], 'exception' => $e]);

            return false;
        }
    }

    /**
     * Emlékeztető az ügyfélnek a foglalás előtti napon (az ütemező hívja). Igaz, ha a levél kiment; a hibát naplózzuk.
     *
     * @param array<string, mixed> $appointment
     */
    public function sendReminder(array $appointment): bool
    {
        $ctx = $this->loader->load($appointment);
        if (!self::hasEmail($ctx['customer'])) {
            return false;
        }
        $subject = self::pick(
            $ctx,
            'Emlékeztető – holnap van a foglalásod',
            'Emlékeztető – holnap van az alkalmad: ' . ($ctx['service']['name'] ?? ''),
            'Emlékeztető – holnap van a pálya- / terembérlésed',
        );

        return $this->send('appointment-reminder', $ctx, (string) $ctx['customer']['email'], $subject, $this->variables($ctx), false);
    }
}
