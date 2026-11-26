<?php

declare(strict_types=1);

namespace App\Passes;

use App\Activity\ActivityLogger;
use App\Invoicing\InvoiceJobs;
use App\Mail\EmailFormat;
use App\Register\CashRegister;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Bérlet / utalvány eladása: létrehozás olvasható kóddal, a „kifizetve” pont (a lejárat itt indul, kódot tartalmazó levél),
 * ajándék-levél. Átmeneti: a pénztári tétel és az automatikus bizonylat az 5. fázisban kapcsolódik be.
 */
final class PassSales
{
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly PassRepository $passes,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly CashRegister $register,
        private readonly Plans $plans,
        private readonly ActivityLogger $activity,
        private readonly InvoiceJobs $invoiceJobs,
        #[Autowire('%app.name%')] private readonly string $appName,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%app.mail_from_address%')] private readonly string $fromAddress,
    ) {
    }

    /** Olvasható, összetéveszthetetlen kód (nincs 0/O, 1/I) – pl. K7X2-M9PD. */
    public function generateCode(): string
    {
        do {
            $raw = '';
            for ($i = 0; $i < 8; ++$i) {
                $raw .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
            $code = substr($raw, 0, 4) . '-' . substr($raw, 4);
        } while ($this->passes->codeExists($code));

        return $code;
    }

    /**
     * Új, még kifizetetlen bérlet / utalvány – a keret beáll, a lejárat a fizetéskor indul.
     *
     * @param array<string, mixed> $type
     */
    public function newPass(int $businessId, array $type, string $purchaserEmail, string $source, ?string $recipientName, ?string $recipientEmail, ?string $senderName, ?string $giftMessage): int
    {
        return $this->passes->insertPass([
            'uuid' => self::uuid(), 'business_id' => $businessId, 'pass_type_id' => $type['id'], 'code' => $this->generateCode(),
            'purchaser_email' => $purchaserEmail, 'source' => $source, 'payment_status' => 'pending',
            'recipient_name' => $recipientName, 'recipient_email' => $recipientEmail, 'sender_name' => $senderName, 'gift_message' => $giftMessage,
            'sessions_remaining' => $type['kind'] === 'pass' ? $type['sessions_count'] : null,
            'balance_huf' => $type['kind'] === 'voucher' ? $type['value_huf'] : null,
        ], $this->stamp());
    }

    /**
     * Pultos eladás: a vevő a helyszínen fizet. Ugyanazon a „kifizetve” ponton megy át, mint az online vásárlás.
     *
     * @param array<string, mixed> $business
     * @param array<string, mixed> $type
     *
     * @return array<string, mixed>
     */
    public function sellAtDesk(array $business, array $type, string $paymentMethod, ?string $purchaserEmail, ?string $recipientName, ?string $recipientEmail, ?string $senderName, ?string $giftMessage, ?int $sellerId = null): array
    {
        // A purchaser_email kötelező oszlop – pultnál gyakran nincs, ilyenkor a vállalkozásé.
        $hasPurchaser = $purchaserEmail !== null && trim($purchaserEmail) !== '';
        $id = $this->db->transactional(function () use ($business, $type, $paymentMethod, $purchaserEmail, $hasPurchaser, $recipientName, $recipientEmail, $senderName, $giftMessage, $sellerId): int {
            $id = $this->newPass((int) $business['id'], $type, $hasPurchaser ? trim((string) $purchaserEmail) : (string) $business['email'], 'desk', $recipientName, $recipientEmail, $senderName, $giftMessage);
            // Ha a Pénztár elérhető, pénztári tétel is lesz (zárt napon az egész eladás elutasítva).
            if ($this->plans->hasFeature((int) $business['id'], 'register')) {
                $this->register->record([
                    'business_id' => $business['id'], 'kind' => 'income', 'method' => $paymentMethod, 'amount_huf' => $type['price_huf'],
                    'customer_pass_id' => $id, 'recorded_by' => $sellerId,
                    'description' => ($type['kind'] === 'voucher' ? 'Utalvány: ' : 'Bérlet: ') . $type['name'] . ' (' . ($this->passes->findById($id)['code'] ?? '') . ')',
                ]);
            }

            return $id;
        });

        if ($hasPurchaser) {
            $this->markPaid($id, $paymentMethod);
        } else {
            // A vásárlói visszaigazoló csak akkor megy, ha tényleg a vevő címe (különben a vállalkozás kapná a saját eladásáról).
            $this->markPaidSilently($id, $paymentMethod, (int) $type['validity_days']);
            $this->sendGiftEmail($id);
            // A vevő címe nélküli pultos eladás nem megy át a markPaid-on: a bizonylat innen indul.
            $this->invoiceJobs->createPassInvoice($id, $paymentMethod);
        }

        $pass = $this->passes->findById($id) ?? [];
        $this->activity->record((int) $business['id'], 'created', 'CustomerPass', $id, ($type['kind'] === 'voucher' ? 'Utalvány: ' : 'Bérlet: ') . $type['name'] . ' (' . ($pass['code'] ?? '') . ')', ActivityLogger::snapshot($pass, ['code', 'payment_status', 'sessions_remaining', 'balance_huf', 'source', 'recipient_name']));

        return $pass;
    }

    /** Kifizetve: itt indul a lejárat, és innen megy ki a kódot tartalmazó e-mail (egyszer). */
    public function markPaid(int $passId, string $paymentMethod): void
    {
        $transitioned = $this->db->transactional(function () use ($passId, $paymentMethod): bool {
            $pass = $this->db->fetchAssociative('SELECT * FROM customer_passes WHERE id = ? FOR UPDATE', [$passId]);
            if ($pass === false || $pass['payment_status'] === 'paid') {
                return false;
            }
            $type = $this->passes->typeById((int) $pass['pass_type_id']);
            $this->applyPaid($passId, $paymentMethod, (int) ($type['validity_days'] ?? 365));

            return true;
        });
        if (!$transitioned) {
            return;
        }
        // Automatikus számla / nyugta a kifizetett bérletről (a hiba nem akasztja meg a vásárlást).
        $this->invoiceJobs->createPassInvoice($passId, $paymentMethod);

        $pass = $this->passes->findById($passId);
        $type = $pass === null ? null : $this->passes->typeById((int) $pass['pass_type_id']);
        $business = $pass === null ? null : $this->db->fetchAssociative('SELECT * FROM businesses WHERE id = ?', [$pass['business_id']]);
        if ($pass === null || $type === null || !$business) {
            return;
        }
        try {
            $kind = $type['kind'] === 'voucher' ? 'Ajándékutalványod' : 'Bérleted';
            $this->mailer->send($this->email((string) $pass['purchaser_email'], $kind . ' – ' . $business['name'], 'emails/pass-purchased.html.twig', $this->variables($pass, $business, $type)));
        } catch (\Throwable $e) {
            $this->logger->warning('Bérlet-kód e-mail küldése sikertelen (bérlet: {id})', ['id' => $passId, 'exception' => $e]);
        }
        $this->sendGiftEmail($passId);
    }

    /** Ajándéknál a megajándékozott saját e-mailje – egyszer (gift_sent_at). */
    public function sendGiftEmail(int $passId): void
    {
        $pass = $this->passes->findById($passId);
        if ($pass === null || ($pass['recipient_email'] ?? '') === '' || $pass['gift_sent_at'] !== null) {
            return;
        }
        try {
            $business = $this->db->fetchAssociative('SELECT * FROM businesses WHERE id = ?', [$pass['business_id']]);
            $type = $this->passes->typeById((int) $pass['pass_type_id']);
            if (!$business || $type === null) {
                return;
            }
            $from = ($pass['sender_name'] ?? '') !== '' ? $pass['sender_name'] . ' ' : '';
            $this->mailer->send($this->email((string) $pass['recipient_email'], '🎁 ' . $from . 'ajándékot küldött neked – ' . $business['name'], 'emails/gift-voucher-received.html.twig', $this->variables($pass, $business, $type)));
            $this->passes->updatePass($passId, ['gift_sent_at' => $this->stamp()], $this->stamp());
        } catch (\Throwable $e) {
            $this->logger->warning('Ajándék-utalvány e-mail küldése sikertelen (bérlet: {id})', ['id' => $passId, 'exception' => $e]);
        }
    }

    /** A nyomtatható utalvány-oldal – a uuid kitalálhatatlan, a kód maga nincs az URL-ben. @param array<string, mixed> $pass */
    public function voucherUrl(array $pass): string
    {
        return rtrim($this->frontendUrl, '/') . '/utalvany/' . $pass['uuid'];
    }

    private function markPaidSilently(int $passId, string $paymentMethod, int $validityDays): void
    {
        $this->applyPaid($passId, $paymentMethod, $validityDays);
    }

    private function applyPaid(int $passId, string $paymentMethod, int $validityDays): void
    {
        $days = $validityDays === 0 ? 365 : $validityDays;
        $this->passes->updatePass($passId, [
            'payment_status' => 'paid', 'payment_method' => $paymentMethod,
            'expires_at' => $this->clock->now()->modify("+{$days} days")->format('Y-m-d H:i:s'),
        ], $this->stamp());
    }

    /**
     * @param array<string, mixed> $context
     */
    private function email(string $to, string $subject, string $template, array $context): TemplatedEmail
    {
        return (new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->appName))
            ->to($to)
            ->subject($subject)
            ->htmlTemplate($template)
            ->context($context);
    }

    /**
     * @param array<string, mixed> $pass
     * @param array<string, mixed> $business
     * @param array<string, mixed> $type
     *
     * @return array<string, mixed>
     */
    private function variables(array $pass, array $business, array $type): array
    {
        return [
            'code' => $pass['code'], 'typeName' => $type['name'],
            'isVoucher' => $type['kind'] === 'voucher', 'isPass' => $type['kind'] === 'pass',
            'sessionsRemaining' => $pass['sessions_remaining'],
            'serviceName' => $type['service_id'] === null ? null : $this->passes->serviceName((int) $type['service_id']),
            'balance' => EmailFormat::number((int) ($pass['balance_huf'] ?? 0)),
            'expiresAt' => $pass['expires_at'] === null ? null : (new \DateTimeImmutable($pass['expires_at']))->format('Y. m. d.'),
            'recipientName' => $pass['recipient_name'], 'recipientEmail' => $pass['recipient_email'],
            'senderName' => $pass['sender_name'], 'giftMessage' => $pass['gift_message'],
            'voucherUrl' => $this->voucherUrl($pass),
            'bookingUrl' => rtrim($this->frontendUrl, '/') . '/booking/' . rawurlencode((string) $business['slug']),
            'businessName' => $business['name'],
        ];
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $h = bin2hex($b);

        return sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20, 12));
    }
}
