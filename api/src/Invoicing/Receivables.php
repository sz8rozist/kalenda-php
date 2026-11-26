<?php

declare(strict_types=1);

namespace App\Invoicing;

use App\Http\ApiException;
use App\Mail\EmailFormat;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Kintlévőségek: fizetési emlékeztetők (a Laravel ReceivablesService emlékeztető része). A kifizetettnek jelölés az
 * {@see InvoiceService}-ben él.
 */
final class Receivables
{
    /** Automatikus emlékeztetők felső korlátja és gyakorisága. */
    public const MAX_AUTO_REMINDERS = 3;
    public const REMINDER_INTERVAL_DAYS = 7;

    public function __construct(
        private readonly Connection $db,
        private readonly InvoicingRepository $repo,
        private readonly Plans $plans,
        private readonly MailerInterface $mailer,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.name%')] private readonly string $appName,
        #[Autowire('%app.mail_from_address%')] private readonly string $fromAddress,
    ) {
    }

    /**
     * Fizetési emlékeztető a vevőnek (a vállalkozó kézi gombja és az automatikus napi futás közös lépése).
     *
     * @param array<string, mixed> $invoice
     */
    public function sendReminder(array $invoice): void
    {
        $customer = $this->repo->customer((int) $invoice['customer_id']);
        $business = $this->db->fetchAssociative('SELECT * FROM businesses WHERE id = ?', [$invoice['business_id']]) ?: throw ApiException::notFound();
        $email = trim((string) ($customer['email'] ?? ''));
        if ($invoice['paid_at'] !== null || $invoice['cancelled_at'] !== null) {
            throw ApiException::field('invoice', 'Kifizetett vagy sztornózott számláról nem megy emlékeztető.');
        }
        if ($email === '') {
            throw ApiException::field('invoice', 'A vevőnek nincs e-mail címe – az emlékeztető nem küldhető el.');
        }
        $today = $this->clock->now()->format('Y-m-d');
        $number = (string) ($invoice['number'] ?? '');
        $message = (new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->appName))
            ->to($email)
            ->subject('Fizetési emlékeztető – ' . ($number === '' ? 'számla' : $number) . ' – ' . $business['name'])
            ->htmlTemplate('emails/invoice-payment-reminder.html.twig')
            ->context([
                'customerName' => trim((string) ($customer['name'] ?? '')) === '' ? 'Partnerünk' : $customer['name'],
                'overdue' => $invoice['due_date'] !== null && $invoice['due_date'] < $today,
                'number' => $number,
                'issuedAt' => $invoice['issued_at'] === null ? null : EmailFormat::dateTime(new \DateTimeImmutable($invoice['issued_at'])),
                'dueDate' => $invoice['due_date'] === null ? null : (new \DateTimeImmutable($invoice['due_date']))->format('Y. m. d.'),
                'total' => EmailFormat::number((int) $invoice['total_huf']),
                'businessName' => $business['name'],
            ]);
        // A vevő válasza a vállalkozóhoz menjen, ne a rendszer címére.
        if (trim((string) ($business['email'] ?? '')) !== '') {
            $message->replyTo(new Address((string) $business['email'], (string) $business['name']));
        }
        $this->mailer->send($message);

        $this->repo->updateStandalone((int) $invoice['id'], [
            'last_reminder_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'reminder_count' => (int) $invoice['reminder_count'] + 1,
        ], $this->clock->now()->format('Y-m-d H:i:s'));
    }

    /**
     * Napi automatikus emlékeztetők: csak ahol a vállalkozó bekapcsolta, lejárt, e-mail címes számlákra, legfeljebb
     * {@see MAX_AUTO_REMINDERS}-szor, {@see REMINDER_INTERVAL_DAYS} naponként. A kiküldöttek száma.
     */
    public function sendDueReminders(): int
    {
        $now = $this->clock->now();
        $sent = 0;
        foreach ($this->db->fetchAllAssociative(
            'SELECT i.* FROM standalone_invoices i
             WHERE i.paid_at IS NULL AND i.cancelled_at IS NULL AND i.due_date IS NOT NULL AND i.due_date < ? AND i.reminder_count < ?
               AND (i.last_reminder_at IS NULL OR i.last_reminder_at <= ?)
               AND EXISTS (SELECT 1 FROM businesses b WHERE b.id = i.business_id AND b.auto_payment_reminders = 1)
               AND EXISTS (SELECT 1 FROM customers c WHERE c.id = i.customer_id AND c.email IS NOT NULL)',
            [$now->format('Y-m-d'), self::MAX_AUTO_REMINDERS, $now->modify('-' . self::REMINDER_INTERVAL_DAYS . ' days')->format('Y-m-d H:i:s')],
        ) as $invoice) {
            if (!$this->plans->hasFeature((int) $invoice['business_id'], 'standalone_invoicing')) {
                continue;
            }
            try {
                $this->sendReminder($invoice);
                ++$sent;
            } catch (\Throwable $e) {
                $this->logger->error('Fizetési emlékeztető küldése sikertelen (számla: {id})', ['id' => $invoice['id'], 'exception' => $e]);
            }
        }

        return $sent;
    }
}
