<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiException;
use App\Http\Throttle;
use App\PublicBooking\MyBookings;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** „Foglalásaim”: a vendég e-mailben kapott linkkel látja az összes foglalását (bejelentkezés nélkül). */
#[Route('/api/v1/public/my-bookings')]
final class MyBookingsController extends AbstractController
{
    public function __construct(private readonly MyBookings $service, private readonly Throttle $throttle)
    {
    }

    #[Route('/request', methods: ['POST'])]
    public function request(Request $request): JsonResponse
    {
        // Levélküldés: a jelszó-visszaállítás szigorú keretét használjuk (e-mail-bombázás ellen).
        $this->throttle->passwordReset($request);
        $email = $request->toArray()['email'] ?? null;
        if (!is_string($email) || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false) {
            throw ApiException::field('email', 'Adj meg egy érvényes e-mail-címet.');
        }
        $this->service->requestLink($email);

        return new JsonResponse(['message' => 'Ha ezzel a címmel van foglalásod, elküldtük a linket.']);
    }

    #[Route('/{token}', methods: ['GET'], requirements: ['token' => '[A-Za-z0-9_.\-]+'])]
    public function list(string $token, Request $request): JsonResponse
    {
        $this->throttle->public($request);

        return new JsonResponse($this->service->list($token));
    }
}
