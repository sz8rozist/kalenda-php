<?php

declare(strict_types=1);

namespace App\Reviews;

use App\Dto\Request\ReviewSubmitRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Mail\EmailFormat;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/** Értékelés a foglalás után kiküldött linkről (token). */
final class PublicReviewService
{
    public function __construct(
        private readonly Connection $db,
        private readonly MailerInterface $mailer,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.name%')] private readonly string $appName,
        #[Autowire('%app.mail_from_address%')] private readonly string $fromAddress,
    ) {
    }

    /** @return array<string, mixed> */
    public function show(string $token): array
    {
        return $this->present($this->find($token));
    }

    /** @return array<string, mixed> */
    public function submit(string $token, ReviewSubmitRequest $request): array
    {
        $review = $this->find($token);
        // Egyszer lehet értékelni – az újraküldés nem írja felül.
        if ($review['submitted_at'] !== null) {
            throw ApiException::field('rating', 'Ezt az időpontot már értékelted.');
        }

        $rating = (int) $request->rating;
        $stamp = $this->clock->now()->format('Y-m-d H:i:s');
        $this->db->update('reviews', [
            'rating' => $rating,
            // Szöveget csak alacsony értékelésnél tárolunk – a magas értékelés a Google-ön folytatódik (google_review_url).
            'feedback' => $rating <= 3 ? $request->feedback : null,
            'submitted_at' => $stamp,
            'updated_at' => $stamp,
        ], ['id' => $review['id']]);
        $review = $this->find($token);

        // Alacsony értékelés → azonnali riasztás a tulajdonosnak.
        $business = $this->db->fetchAssociative('SELECT name, email FROM businesses WHERE id = ?', [$review['business_id']]);
        if ($rating <= 3 && $business !== false && ($business['email'] ?? '') !== '') {
            try {
                $this->mailer->send((new TemplatedEmail())
                    ->from(new Address($this->fromAddress, $this->appName))
                    ->to((string) $business['email'])
                    ->subject(sprintf('⚠ %d csillagos értékelés érkezett', $rating))
                    ->htmlTemplate('emails/negative-feedback-alert.html.twig')
                    ->context($this->alertVariables($review, $rating)));
            } catch (\Throwable $e) {
                $this->logger->warning('Negatív értékelés riasztás küldése sikertelen (értékelés: {id})', ['id' => $review['id'], 'exception' => $e]);
            }
        }

        return $this->present($review);
    }

    /** @return array<string, mixed> */
    private function find(string $token): array
    {
        $row = $token === '' ? false : $this->db->fetchAssociative('SELECT * FROM reviews WHERE token = ?', [$token]);

        return $row !== false ? $row : throw ApiException::notFound('No query results for model [App\\Models\\Review]');
    }

    /**
     * @param array<string, mixed> $review
     *
     * @return array<string, mixed>
     */
    private function alertVariables(array $review, int $rating): array
    {
        $appointment = $this->db->fetchAssociative('SELECT * FROM appointments WHERE id = ?', [$review['appointment_id']]) ?: null;
        $customer = $review['customer_id'] === null ? false : $this->db->fetchOne('SELECT name FROM customers WHERE id = ?', [$review['customer_id']]);

        return [
            'rating' => $rating,
            'customerName' => $customer === false ? null : $customer,
            'serviceName' => $appointment === null ? null : ($this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$appointment['service_id']]) ?: null),
            'startsAt' => $appointment === null ? '' : EmailFormat::dateTime(new \DateTimeImmutable($appointment['starts_at'])),
            'staffName' => $appointment === null ? null : ($this->db->fetchOne('SELECT name FROM staff WHERE id = ?', [$appointment['staff_id']]) ?: null),
            'feedback' => $review['feedback'],
        ];
    }

    /**
     * @param array<string, mixed> $review
     *
     * @return array<string, mixed>
     */
    private function present(array $review): array
    {
        $business = $this->db->fetchAssociative('SELECT name, google_review_url FROM businesses WHERE id = ?', [$review['business_id']]) ?: null;
        $appointment = $this->db->fetchAssociative('SELECT service_id, starts_at FROM appointments WHERE id = ?', [$review['appointment_id']]) ?: null;
        $service = $appointment === null ? false : $this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$appointment['service_id']]);

        return [
            'business_name' => $business['name'] ?? null,
            'service_name' => $service === false ? null : $service,
            'appointment_date' => $appointment === null ? null : ApiDates::local(new \DateTimeImmutable($appointment['starts_at'])),
            'already_submitted' => $review['submitted_at'] !== null,
            'rating' => $review['rating'] === null ? null : (int) $review['rating'],
            'google_review_url' => $business['google_review_url'] ?? null,
        ];
    }
}
