<?php

declare(strict_types=1);

namespace App\Business;

use App\Entity\Business;
use App\Http\ApiException;
use App\Repository\BusinessRepository;
use App\Security\CurrentUser;

/**
 * A {business} útvonal-paraméter feloldása és a BusinessPolicy: csak a tulajdonos érheti el
 * (a Laravel route-model binding + "can:view,business").
 */
final class BusinessAccess
{
    public function __construct(
        private readonly BusinessRepository $businesses,
        private readonly CurrentUser $currentUser,
    ) {
    }

    public function owned(int $businessId): Business
    {
        $business = $this->businesses->find($businessId)
            ?? throw ApiException::notFound(sprintf('No query results for model [App\\Models\\Business] %d', $businessId));

        if ($business->getUserId() !== $this->currentUser->user()->getId()) {
            throw ApiException::forbidden('Ez a vállalkozás nem a tiéd.');
        }

        return $business;
    }
}
