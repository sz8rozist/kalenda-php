<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\AppointmentContextLoader;
use App\Booking\CalendarInvites;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** A foglaláshoz tartozó .ics letöltése a kezelő tokennel (a levelekben az "Apple / egyéb naptár" gomb). */
final class CalendarInviteController extends AbstractController
{
    #[Route('/booking/invite/{token}/idopont.ics', methods: ['GET'])]
    public function __invoke(string $token, Connection $db, AppointmentContextLoader $loader, CalendarInvites $invites): Response
    {
        $appointment = $token === '' ? false : $db->fetchAssociative('SELECT * FROM appointments WHERE manage_token = ?', [$token]);
        if ($appointment === false) {
            throw new NotFoundHttpException();
        }

        return new Response($invites->generate($loader->load($appointment)), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="idopont.ics"',
        ]);
    }
}
