<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\XsrfCookie;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CsrfCookieController extends AbstractController
{
    /** GET /sanctum/csrf-cookie – a webes felület innen kapja az XSRF-TOKEN cookie-t a bejelentkezés előtt. */
    #[Route('/sanctum/csrf-cookie', methods: ['GET'])]
    public function csrfCookie(Request $request): Response
    {
        $request->attributes->set(XsrfCookie::ISSUE, true);

        return new Response(null, 204);
    }
}
