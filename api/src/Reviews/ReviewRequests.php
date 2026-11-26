<?php

declare(strict_types=1);

namespace App\Reviews;

use App\Mail\EmailFormat;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Értékelés-kérő levél a lezárt foglalás után (a Laravel SendReviewRequest job). A hívó az ütemező (a következő fázisokban):
 * lezárt foglalások, amelyek után még nem kértünk véleményt, és a vállalkozásnál be van kapcsolva a funkció.
 */
final class ReviewRequests
{
    private const TOKEN_ALPHABET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    public function __construct(
        private readonly Connection $db,
        private readonly MailerInterface $mailer,
        private readonly ClockInterface $clock,
        #[Autowire('%app.name%')] private readonly string $appName,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%app.mail_from_address%')] private readonly string $fromAddress,
    ) {
    }

    /** A lezárt foglalások jelöltjei az időablakban. @return list<array<string, mixed>> */
    public function candidates(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT a.* FROM appointments a
             WHERE a.status = 'completed' AND a.ends_at >= ? AND a.ends_at <= ?
               AND EXISTS (SELECT 1 FROM businesses b WHERE b.id = a.business_id AND b.reviews_enabled = 1)
               AND NOT EXISTS (SELECT 1 FROM reviews r WHERE r.appointment_id = a.id)",
            [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')],
        );
    }

    /**
     * Értékelés-rekord + kérő levél egy foglalásra. Igaz, ha a levél kiment.
     *
     * @param array<string, mixed> $appointment
     */
    public function request(array $appointment): bool
    {
        $customer = $appointment['customer_id'] === null ? false : $this->db->fetchAssociative('SELECT * FROM customers WHERE id = ?', [$appointment['customer_id']]);
        if ($customer === false || ($customer['email'] ?? '') === '') {
            return false;
        }

        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $token = '';
        for ($i = 0; $i < 48; ++$i) {
            $token .= self::TOKEN_ALPHABET[random_int(0, strlen(self::TOKEN_ALPHABET) - 1)];
        }
        $this->db->insert('reviews', [
            'business_id' => $appointment['business_id'], 'appointment_id' => $appointment['id'], 'customer_id' => $customer['id'],
            'token' => $token, 'requested_at' => $stamp, 'created_at' => $stamp, 'updated_at' => $stamp,
        ]);

        $business = $this->db->fetchAssociative('SELECT name FROM businesses WHERE id = ?', [$appointment['business_id']]) ?: ['name' => ''];
        $service = $this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$appointment['service_id']]);
        $front = rtrim($this->frontendUrl, '/') . '/velemeny/' . rawurlencode($token);

        $this->mailer->send((new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->appName))
            ->to((string) $customer['email'])
            ->subject('Milyen volt? – ' . $business['name'])
            ->htmlTemplate('emails/review-request.html.twig')
            ->context([
                'customerName' => $customer['name'] ?: 'Vendégünk',
                'serviceName' => $service === false ? 'szolgáltatás' : $service,
                'dateText' => (new \DateTimeImmutable($appointment['starts_at']))->format('Y. m. d.'),
                'starUrls' => array_map(static fn (int $n) => $front . '?r=' . $n, range(1, 5)),
                'businessName' => $business['name'],
            ]));

        return true;
    }
}
