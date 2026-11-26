<?php

declare(strict_types=1);

namespace App\PublicBooking;

use App\Http\ApiException;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * „Foglalásaim”: a vendég megadja az e-mail-címét, kap egy linket, és ott látja az összes (vállalkozástól független) foglalását.
 * A link állapotmentes: az e-mail-cím és a lejárat HMAC-aláírással védett (nem kell hozzá tábla). A listában a foglalás-kezelő
 * tokenek is szerepelnek, ezért a linket csak az e-mail-cím birtokosa kapja meg.
 */
final class MyBookings
{
    private const VALID_HOURS = 24;
    private const MAX_ROWS = 60;

    public function __construct(
        private readonly Connection $db,
        private readonly PublicAppointmentMapper $mapper,
        private readonly ClockInterface $clock,
        private readonly MailerInterface $mailer,
        #[Autowire('%kernel.secret%')] private readonly string $secret,
        #[Autowire('%app.name%')] private readonly string $appName,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%app.mail_from_address%')] private readonly string $fromAddress,
    ) {
    }

    /**
     * A link kiküldése. Ismeretlen címre is ugyanaz a válasz (ne lehessen kipróbálni, kinek van foglalása).
     */
    public function requestLink(string $email): void
    {
        $email = mb_strtolower(trim($email));
        $name = $this->db->fetchOne('SELECT c.name FROM customers c JOIN appointments a ON a.customer_id = c.id WHERE LOWER(c.email) = ? ORDER BY a.id DESC LIMIT 1', [$email]);
        if ($name === false) {
            return;
        }
        $url = rtrim($this->frontendUrl, '/') . '/foglalasaim/' . $this->sign($email);
        $this->mailer->send((new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->appName))
            ->to(new Address($email, (string) $name))
            ->subject(sprintf('A foglalásaid – %s', $this->appName))
            ->htmlTemplate('emails/my-bookings-link.html.twig')
            ->context(['url' => $url, 'name' => $name, 'validHours' => self::VALID_HOURS, 'appName' => $this->appName]));
    }

    /**
     * @return array{email: string, bookings: list<array<string, mixed>>}
     */
    public function list(string $token): array
    {
        $email = $this->verify($token);
        $rows = $this->db->fetchAllAssociative(
            'SELECT a.* FROM appointments a JOIN customers c ON c.id = a.customer_id WHERE LOWER(c.email) = ? ORDER BY a.starts_at DESC LIMIT ' . self::MAX_ROWS,
            [$email],
        );

        return [
            'email' => $email,
            'bookings' => array_map(fn (array $a) => $this->mapper->map($a) + ['manage_token' => $a['manage_token']], $rows),
        ];
    }

    private function sign(string $email): string
    {
        $payload = rtrim(strtr(base64_encode(json_encode(['e' => $email, 'x' => $this->clock->now()->getTimestamp() + self::VALID_HOURS * 3600], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $payload . '.' . hash_hmac('sha256', $payload, $this->secret);
    }

    private function verify(string $token): string
    {
        [$payload, $mac] = array_pad(explode('.', $token, 2), 2, '');
        $data = null;
        if ($payload !== '' && hash_equals(hash_hmac('sha256', $payload, $this->secret), $mac)) {
            $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
        }
        if (!is_array($data) || !isset($data['e'], $data['x']) || !is_string($data['e'])) {
            throw ApiException::notFound('A link érvénytelen.');
        }
        if ((int) $data['x'] < $this->clock->now()->getTimestamp()) {
            throw new ApiException(410, 'A link lejárt – kérj újat.');
        }

        return $data['e'];
    }
}
