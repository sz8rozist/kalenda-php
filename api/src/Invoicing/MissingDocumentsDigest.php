<?php

declare(strict_types=1);

namespace App\Invoicing;

use App\Mail\EmailFormat;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Napi összefoglaló e-mail a bizonylat nélkül maradt tételekről: ha az automatikus kiállítás elbukott, és minden újrapróba elfogyott,
 * a vállalkozó így sem felejtheti el – addig minden reggel kap egy levelet, amíg van hiányzó tétel.
 */
final class MissingDocumentsDigest
{
    /** A levélben legfeljebb ennyi tétel szerepel; a többit a darabszám jelzi. */
    private const LISTED = 10;

    public function __construct(
        private readonly Connection $db,
        private readonly DocumentService $documents,
        private readonly InvoicingService $invoicing,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.name%')] private readonly string $appName,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%app.mail_from_address%')] private readonly string $fromAddress,
    ) {
    }

    /** A levelet kapott vállalkozások száma. */
    public function sendDigest(): int
    {
        $sent = 0;
        foreach ($this->db->fetchAllAssociative('SELECT * FROM businesses WHERE billingo_enabled = 1') as $row) {
            try {
                if (trim((string) ($row['email'] ?? '')) === '') {
                    continue;
                }
                $items = $this->documents->missingFor($this->invoicing->business((int) $row['id']) ?? []);
                if ($items === []) {
                    continue;
                }
                $total = array_sum(array_map(static fn (array $i) => (int) $i['amount_huf'], $items));
                $rows = array_map(static fn (array $i) => [
                    'customer' => $i['customer'] ?? '', 'description' => $i['description'] ?? '', 'amount' => EmailFormat::number((int) $i['amount_huf']),
                ], array_slice($items, 0, self::LISTED));
                $this->mailer->send((new TemplatedEmail())
                    ->from(new Address($this->fromAddress, $this->appName))
                    ->to((string) $row['email'])
                    ->subject('Bizonylat nélkül maradt ' . count($items) . ' tétel – ' . $row['name'])
                    ->htmlTemplate('emails/missing-documents-digest.html.twig')
                    ->context([
                        'businessName' => $row['name'], 'count' => count($items), 'total' => EmailFormat::number($total), 'windowDays' => DocumentService::MISSING_WINDOW_DAYS,
                        'items' => $rows, 'more' => max(0, count($items) - self::LISTED),
                        'link' => rtrim($this->frontendUrl, '/') . '/business/' . $row['id'] . '/invoices?tab=missing',
                    ]));
                ++$sent;
            } catch (\Throwable $e) {
                $this->logger->warning('Hiányzó bizonylatok napi összefoglalója sikertelen (vállalkozás #{id})', ['id' => $row['id'], 'exception' => $e]);
            }
        }

        return $sent;
    }
}
