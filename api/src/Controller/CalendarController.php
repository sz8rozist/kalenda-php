<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\CalendarService;
use App\Http\ApiException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Naptár-rács adatai egy időtartományra: foglalások, szabadnapok, szabadságok és a vállalkozás zárvatartásai. */
#[Route('/api/v1/businesses/{business}/calendar', requirements: ['business' => '\d+'], methods: ['GET'])]
final class CalendarController extends AbstractController
{
    public function __invoke(int $business, Request $request, CalendarService $service): JsonResponse
    {
        $range = [];
        foreach (['from', 'to'] as $field) {
            $value = $request->query->get($field);
            if ($value === null) {
                throw ApiException::field($field, 'A mező megadása kötelező.');
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);
            if ($date === false || $date->format('Y-m-d') !== $value) {
                throw ApiException::field($field, 'Az érték formátuma érvénytelen.');
            }
            $range[$field] = $date;
        }

        return new JsonResponse($service->calendar($business, $range['from'], $range['to']));
    }
}
