<?php

declare(strict_types=1);

namespace App\Waitlist;

use App\Dto\Request\WaitlistSubscribeRequest;
use App\Http\ApiException;
use App\Offering\ServiceRepository;
use App\PublicBooking\PublicBusinesses;
use App\Repository\BusinessRepository;
use App\Staff\StaffRepository;
use App\Subscription\Plans;
use Psr\Clock\ClockInterface;

/** Feliratkozás a várólistára a nyilvános oldalról, és leiratkozás a levélben kapott linkkel. */
final class PublicWaitlistService
{
    public function __construct(
        private readonly WaitlistRepository $waitlist,
        private readonly PublicBusinesses $businesses,
        private readonly BusinessRepository $businessRepository,
        private readonly ServiceRepository $services,
        private readonly StaffRepository $staff,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
    ) {
    }

    public function subscribe(string $slug, WaitlistSubscribeRequest $request): string
    {
        $business = $this->businesses->activeBySlug($slug);
        $businessId = (int) $business->getId();
        if (!$this->plans->hasFeature($businessId, 'waitlist')) {
            throw ApiException::forbidden('A várólista jelenleg nem elérhető ennél a vállalkozásnál.');
        }
        $service = $this->services->find($businessId, (int) $request->serviceId);
        if ($service === null || !$service['is_active']) {
            throw ApiException::field('service_id', 'A kiválasztott szolgáltatás érvénytelen.');
        }
        if ($request->staffId !== null && !$this->staff->existsInBusiness($request->staffId, $businessId)) {
            throw ApiException::field('staff_id', 'A kiválasztott munkatárs érvénytelen.');
        }
        if ($request->preferredDate !== null && $request->preferredDate->format('Y-m-d') < $this->clock->now()->format('Y-m-d')) {
            throw ApiException::field('preferred_date', 'A kért nap nem lehet múltbeli.');
        }
        if ($this->waitlist->findActive($businessId, (int) $request->serviceId, (string) $request->customerEmail) !== []) {
            throw ApiException::field('customer_email', 'Ezzel az e-mail címmel már feliratkoztál erre a szolgáltatásra.');
        }

        $this->waitlist->insert($businessId, [
            'service_id' => $request->serviceId,
            'staff_id' => $request->staffId,
            'customer_name' => $request->customerName,
            'customer_email' => $request->customerEmail,
            'customer_phone' => $request->customerPhone,
            'preferred_date' => $request->preferredDate?->format('Y-m-d'),
        ], $this->clock->now()->format('Y-m-d H:i:s'));

        // A leiratkozó token szándékosan nincs a válaszban: a levélben kapja meg az, aki az e-mail cím valódi tulajdonosa.
        return 'Sikeresen feliratkoztál a várólistára! Értesítünk, ha felszabadul egy időpont.';
    }

    /** @return array{service_name: ?string, business_name: ?string, business_slug: ?string} */
    public function remove(string $token): array
    {
        $entry = $this->waitlist->findByToken($token) ?? throw ApiException::notFound('No query results for model [App\\Models\\Waitlist]');
        if (in_array($entry['status'], ['waiting', 'notified'], true)) {
            $this->waitlist->update((int) $entry['id'], ['status' => 'expired'], $this->clock->now()->format('Y-m-d H:i:s'));
        }
        $business = $this->businessRepository->find((int) $entry['business_id']);
        $service = $this->services->find((int) $entry['business_id'], (int) $entry['service_id']);

        return ['service_name' => $service['name'] ?? null, 'business_name' => $business?->getName(), 'business_slug' => $business?->getSlug()];
    }
}
