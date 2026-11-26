<?php

declare(strict_types=1);

namespace App\Booking;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * iCalendar (.ics) a foglaláshoz – a Laravel CalendarInviteService átirata.
 *
 * IDŐZÓNA: a starts_at HELYI (magyar) falióra-időt tárol, ezért itt sem konvertálunk: a tárolt időt írjuk ki
 * TZID=<vállalkozás időzónája> címkével. A modern kliensek az IANA TZID-t VTIMEZONE nélkül is ismerik.
 */
final class CalendarInvites
{
    public function __construct(
        private readonly ClockInterface $clock,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%env(DEFAULT_URI)%')] private readonly string $appUrl,
    ) {
    }

    /**
     * @param array<string, mixed> $ctx a foglalás kontextusa (appointment, service, staff, business)
     */
    public function generate(array $ctx): string
    {
        $a = $ctx['appointment'];
        $tz = $this->timezone($ctx['business']);
        $summary = $this->summary($ctx);
        $manageUrl = $this->manageUrl($a);

        $description = [];
        if (!empty($ctx['staff']['name'])) {
            $description[] = 'Szakember: ' . $ctx['staff']['name'];
        }
        $description[] = 'Kezelés / módosítás: ' . $manageUrl;

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Foglalas//HU',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            // Stabil UID: áthelyezés után is ugyanaz a bejegyzés – a kliens frissíti.
            'UID:' . $a['uuid'] . '@foglalas',
            'DTSTAMP:' . $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'),
            'DTSTART;TZID=' . $tz . ':' . self::local($a['starts_at']),
            'DTEND;TZID=' . $tz . ':' . self::local($a['ends_at']),
            // Növekvő SEQUENCE: áthelyezéskor az újabb .ics felülírja a régit.
            'SEQUENCE:' . $this->sequence($a['updated_at']),
            'SUMMARY:' . self::escape($summary),
            'LOCATION:' . self::escape($this->location($ctx['business'])),
            'DESCRIPTION:' . self::escape(implode('\n', $description), true),
            'URL:' . $manageUrl,
            'STATUS:CONFIRMED',
            'BEGIN:VALARM',
            'TRIGGER:-PT2H',
            'ACTION:DISPLAY',
            'DESCRIPTION:' . self::escape('Közelgő időpont: ' . $summary),
            'END:VALARM',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    /** "Hozzáadás a Google Naptárhoz" – a dátumok helyi idők, a ctz adja az időzónát. @param array<string, mixed> $ctx */
    public function googleCalendarUrl(array $ctx): string
    {
        $a = $ctx['appointment'];

        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action' => 'TEMPLATE',
            'text' => $this->summary($ctx),
            'dates' => self::local($a['starts_at']) . '/' . self::local($a['ends_at']),
            'ctz' => $this->timezone($ctx['business']),
            'location' => $this->location($ctx['business']),
            'details' => 'Kezelés / módosítás: ' . $this->manageUrl($a),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** A backend .ics-letöltő útvonala. @param array<string, mixed> $appointment */
    public function icsUrl(array $appointment): string
    {
        return rtrim($this->appUrl, '/') . '/booking/invite/' . rawurlencode((string) ($appointment['manage_token'] ?? '')) . '/idopont.ics';
    }

    /** @param array<string, mixed> $appointment */
    public function manageUrl(array $appointment): string
    {
        return rtrim($this->frontendUrl, '/') . '/booking/manage/' . rawurlencode((string) ($appointment['manage_token'] ?? ''));
    }

    /** @param array<string, mixed> $ctx */
    private function summary(array $ctx): string
    {
        return trim(($ctx['service']['name'] ?? 'Foglalás') . ' – ' . ($ctx['business']['name'] ?? ''), " –");
    }

    /** @param array<string, mixed>|null $business */
    private function location(?array $business): string
    {
        return trim(($business['name'] ?? '') . ', ' . ($business['address'] ?? ''), ', ');
    }

    /** @param array<string, mixed>|null $business */
    private function timezone(?array $business): string
    {
        return ($business['timezone'] ?? '') === '' ? 'Europe/Budapest' : $business['timezone'];
    }

    private static function local(string $value): string
    {
        return (new \DateTimeImmutable($value))->format('Ymd\THis');
    }

    /** Az updated_at Unix-időbélyege (helyi idő → UTC). */
    private function sequence(?string $updatedAt): int
    {
        return $updatedAt === null ? 0 : (new \DateTimeImmutable($updatedAt))->getTimestamp();
    }

    /**
     * Teljes naptár-feed (Google / Apple Naptár feliratkozáshoz): a megadott foglalások és a szabadságok / zárvatartások (egész napos
     * eseményként). A UID stabil, a SEQUENCE az updated_at-ből jön – a kliens így frissít.
     *
     * @param list<array<string, mixed>> $contexts   AppointmentContextLoader::load() eredményei
     * @param list<array<string, mixed>> $leaves     szabadságok (staff_id null = az egész vállalkozás zárva)
     * @param array<int, array<string, mixed>> $staffById munkatársak id szerint (a szabadság feliratához)
     */
    public function buildFeed(string $calendarName, array $contexts, array $leaves, array $staffById, string $timezone, bool $includeStaffName): string
    {
        $stamp = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Foglalas//HU', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:' . self::escape($calendarName),
            'X-WR-TIMEZONE:' . $timezone,
            // Frissítési javaslat a kliensnek (nem mind tiszteli).
            'X-PUBLISHED-TTL:PT1H', 'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
        ];
        foreach ($contexts as $ctx) {
            $a = $ctx['appointment'];
            $summary = trim(
                ($includeStaffName && !empty($ctx['staff']['name']) ? '[' . $ctx['staff']['name'] . '] ' : '')
                . ($ctx['customer']['name'] ?? 'Foglalás') . ' – ' . ($ctx['service']['name'] ?? ''),
                ' –',
            );
            $description = [];
            if (trim((string) ($ctx['customer']['phone'] ?? '')) !== '') {
                $description[] = 'Tel: ' . $ctx['customer']['phone'];
            }
            if (trim((string) ($ctx['customer']['email'] ?? '')) !== '') {
                $description[] = 'Email: ' . $ctx['customer']['email'];
            }
            if (trim((string) ($a['notes'] ?? '')) !== '') {
                $description[] = 'Megjegyzes: ' . $a['notes'];
            }
            $description[] = 'Statusz: ' . $a['status'];
            array_push(
                $lines,
                'BEGIN:VEVENT', 'UID:' . $a['uuid'] . '@foglalas', 'DTSTAMP:' . $stamp,
                'DTSTART;TZID=' . $timezone . ':' . self::local($a['starts_at']), 'DTEND;TZID=' . $timezone . ':' . self::local($a['ends_at']),
                'SEQUENCE:' . $this->sequence($a['updated_at'] ?? null), 'SUMMARY:' . self::escape($summary),
                'DESCRIPTION:' . self::escape(implode('\n', $description), true),
                'STATUS:' . ($a['status'] === 'pending' ? 'TENTATIVE' : 'CONFIRMED'), 'END:VEVENT',
            );
        }
        foreach ($leaves as $leave) {
            $summary = $leave['staff_id'] !== null
                ? "\u{1F334} Szabadság" . ($includeStaffName && isset($staffById[(int) $leave['staff_id']]) ? ' – ' . $staffById[(int) $leave['staff_id']]['name'] : '')
                : "\u{1F3E2} Zárva";
            if (trim((string) ($leave['reason'] ?? '')) !== '') {
                $summary .= ' (' . $leave['reason'] . ')';
            }
            array_push(
                $lines,
                'BEGIN:VEVENT', 'UID:leave-' . $leave['id'] . '@foglalas', 'DTSTAMP:' . $stamp,
                // Egész napos: VALUE=DATE, a DTEND kizáró, ezért +1 nap.
                'DTSTART;VALUE=DATE:' . (new \DateTimeImmutable($leave['date_from']))->format('Ymd'),
                'DTEND;VALUE=DATE:' . (new \DateTimeImmutable($leave['date_to']))->modify('+1 day')->format('Ymd'),
                'SEQUENCE:' . $this->sequence($leave['updated_at'] ?? null), 'SUMMARY:' . self::escape($summary), 'TRANSP:TRANSPARENT', 'END:VEVENT',
            );
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    /** Szöveg-escape az RFC 5545 szerint ( \ ; , és sortörés ). */
    private static function escape(string $text, bool $keepEscapedNewlines = false): string
    {
        $text = str_replace('\\', '\\\\', $text);
        if ($keepEscapedNewlines) {
            // A bemenetben már \n literálként érkezik a sortörés – azt hagyjuk.
            $text = str_replace('\\\\n', '\\n', $text);
        }
        $text = str_replace([';', ','], ['\\;', '\\,'], $text);

        return str_replace(["\r\n", "\n", "\r"], '\\n', $text);
    }

    /** Sor-hajtogatás: 75 bájtnál hosszabb sorok folytatása új sorban, egy szóközzel behúzva; UTF-8 karaktert nem vág ketté. */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $output = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > 74) {
                $output .= ($output === '' ? '' : "\r\n ") . $current;
                $current = '';
            }
            $current .= $char;
        }

        return $output . ($output === '' ? '' : "\r\n ") . $current;
    }
}
