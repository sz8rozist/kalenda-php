<?php

declare(strict_types=1);

namespace App\Payments;

/** Egy Stripe API-hiba (a Stripe saját üzenetével). */
final class StripeApiException extends \RuntimeException
{
}
