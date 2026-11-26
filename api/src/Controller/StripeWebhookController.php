<?php

declare(strict_types=1);

namespace App\Controller;

use App\Payments\PaymentConfirmation;
use App\Payments\StripeClient;
use App\Payments\StripeWebhookService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stripe webhook (szerver-szerver, nincs auth – az aláírás a hitelesítés). Érvénytelen aláírásra is 200 jön
 * („Webhook handler not configured”), hogy a Stripe ne próbálkozzon újra.
 */
final class StripeWebhookController extends AbstractController
{
    public function __construct(
        private readonly StripeClient $stripe,
        private readonly StripeWebhookService $service,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** A törzs nyers szöveg: az aláírás a pontos bájtokra számolódik. */
    #[Route('/webhooks/stripe', methods: ['POST'])]
    public function handle(Request $request): Response
    {
        $event = $this->stripe->verifyWebhook($request->getContent(), $request->headers->get('Stripe-Signature'), time());
        if ($event === null) {
            $this->logger->warning('Stripe webhook: érvénytelen aláírás vagy hiányzó webhook secret.');

            return new Response('Webhook handler not configured', 200, ['Content-Type' => 'text/plain']);
        }
        $this->service->handle($event);

        return new Response('OK', 200, ['Content-Type' => 'text/plain']);
    }
}
