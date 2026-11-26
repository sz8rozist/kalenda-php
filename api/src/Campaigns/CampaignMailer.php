<?php

declare(strict_types=1);

namespace App\Campaigns;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/** A kampánylevél összeállítása és kiküldése: személyre szabás ({nev}), leiratkozó link és RFC 8058 fejlécek. */
final class CampaignMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        #[Autowire('%app.name%')] private readonly string $appName,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%app.mail_from_address%')] private readonly string $fromAddress,
    ) {
    }

    /** Személyre szabás: {nev} / {név} → az ügyfél neve. A szöveg sima szöveg, HTML-t nem engedünk. */
    public static function render(string $text, string $customerName): string
    {
        return str_replace(['{nev}', '{név}'], $customerName, $text);
    }

    /**
     * @param array<string, mixed> $campaign
     * @param array<string, mixed> $business
     */
    public function send(array $campaign, array $business, string $customerName, string $email, ?string $unsubscribeToken): void
    {
        $front = rtrim($this->frontendUrl, '/');
        $unsubscribeUrl = $unsubscribeToken === null ? null : $front . '/leiratkozas/' . $unsubscribeToken;
        // nl2br(e($body)): HTML-escape, a sortörések elé <br />.
        $bodyHtml = nl2br(htmlspecialchars(self::render((string) $campaign['body'], $customerName), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);

        $message = (new TemplatedEmail())
            ->from(new Address($this->fromAddress, $this->appName))
            ->to($email)
            ->subject(self::render((string) $campaign['subject'], $customerName))
            ->htmlTemplate('emails/campaign.html.twig')
            ->context([
                'bodyHtml' => $bodyHtml,
                'businessName' => $business['name'] ?? null,
                'businessAddress' => $business['address'] ?? null,
                'bookingUrl' => ($business['slug'] ?? '') === '' ? null : $front . '/booking/' . rawurlencode((string) $business['slug']),
                'unsubscribeUrl' => $unsubscribeUrl,
            ]);
        if (($business['email'] ?? '') !== '') {
            $message->replyTo(new Address((string) $business['email'], (string) ($business['name'] ?? '')));
        }
        if ($unsubscribeUrl !== null) {
            $message->getHeaders()->addTextHeader('List-Unsubscribe', '<' . $unsubscribeUrl . '>');
            $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        }

        $this->mailer->send($message);
    }
}
