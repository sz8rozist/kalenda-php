<?php

declare(strict_types=1);

namespace App\Controller;

use App\Customers\CustomerProfiles;
use App\Customers\CustomerRepository;
use App\Http\ApiException;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Leiratkozás a marketing-levelekről a levélben kapott tokennel. A GET csak megerősítő oldalt mutat (a levélszűrők
 * link-előnézete ne iratkoztasson le senkit véletlenül); a tényleges leiratkozás POST – ezt hívja a levelezőprogramok
 * egy kattintásos „Leiratkozás” gombja is (RFC 8058).
 */
final class MarketingUnsubscribeController extends AbstractController
{
    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly CustomerProfiles $profiles,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/leiratkozas/{token}', requirements: ['token' => '[A-Za-z0-9]+'], methods: ['GET'])]
    public function show(string $token): Response
    {
        $profile = $this->find($token);

        return $this->render('marketing/unsubscribe.html.twig', [
            'businessName' => $this->customers->businessName((int) $profile['business_id']), 'done' => !(bool) $profile['marketing_consent'], 'token' => $token,
        ]);
    }

    #[Route('/leiratkozas/{token}', requirements: ['token' => '[A-Za-z0-9]+'], methods: ['POST'])]
    public function unsubscribe(string $token): Response
    {
        $profile = $this->find($token);
        if ((bool) $profile['marketing_consent']) {
            $this->profiles->setMarketingConsent($profile, false);
        }

        return $this->render('marketing/unsubscribe.html.twig', [
            'businessName' => $this->customers->businessName((int) $profile['business_id']), 'done' => true, 'token' => $token,
        ]);
    }

    /** @return array<string, mixed> */
    private function find(string $token): array
    {
        return $this->customers->profileByToken($token) ?? throw new NotFoundHttpException('A leiratkozó link érvénytelen.');
    }
}
