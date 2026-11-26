<?php

declare(strict_types=1);

namespace App\Business;

use App\Entity\Business;
use App\Http\ApiDates;
use App\Subscription\Plans;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A vállalkozás adatlapja és a foglalást érintő beállításai – a tulajdonos nézete (a Laravel BusinessResource).
 * A titkos mezők (számlázó-kulcsok, naptár-feed token) sosem kerülnek bele.
 */
final class BusinessMapper
{
    public function __construct(
        private readonly Plans $plans,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%env(bool:ONLINE_PAYMENTS_ENABLED)%')] private readonly bool $onlinePaymentsPlatformEnabled,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(Business $business): array
    {
        $id = (int) $business->getId();
        $subscription = $this->plans->subscription($id);
        $plan = $this->plans->planKey($id);

        return [
            'id' => $id,
            'name' => $business->getName(),
            'slug' => $business->getSlug(),
            'description' => $business->getDescription(),
            'email' => $business->getEmail(),
            'phone' => $business->getPhone(),
            'address' => $business->getAddress(),
            'city' => $business->getCity(),
            'timezone' => $business->getTimezone(),
            'is_active' => $business->isActive(),
            'is_solo' => $business->isSolo(),
            'group_sessions_enabled' => $business->isGroupSessionsEnabled(),
            'rentals_enabled' => $business->isRentalsEnabled(),
            'document_type' => $business->getDocumentType(),
            'booking_url' => $this->bookingUrl($business),
            'plan' => $plan,
            'plan_features' => $this->plans->features($plan),
            'subscription' => [
                'plan' => $plan,
                'status' => $subscription['status'] ?? 'canceled',
                'trial_ends_at' => $subscription['trial_ends_at'] ?? null,
                'trial_days_left' => $this->plans->trialDaysLeft($subscription),
                'locked' => $this->plans->isLocked($id),
            ],
            'policy' => [
                'cancellation_deadline_hours' => $business->getCancellationDeadlineHours(),
                'allow_customer_reschedule' => $business->isAllowCustomerReschedule(),
                'no_show_threshold' => $business->getNoShowThreshold(),
                'no_show_deposit_percentage' => $business->getNoShowDepositPercentage(),
            ],
            'payments' => [
                'deposit_type' => $business->getDepositType(),
                'deposit_percentage' => $business->getDepositPercentage(),
                'refund_cutoff_hours' => $business->getRefundCutoffHours(),
                'can_accept_online_payments' => $this->canAcceptOnlinePayments($business),
                'stripe_connected' => ($business->getStripeAccountId() ?? '') !== '',
                'online_payments_enabled' => $this->onlinePaymentsEnabled($business),
            ],
            'created_at' => ApiDates::utc($business->getCreatedAt()),
        ];
    }

    /** Business::getPublicUrl – a nyilvános foglalási oldal. */
    public function bookingUrl(Business $business): string
    {
        return rtrim($this->frontendUrl, '/') . '/booking/' . rawurlencode($business->getSlug());
    }

    /** A vállalkozó kapcsolója ÉS a globális platform-kapcsoló (ONLINE_PAYMENTS_ENABLED). */
    public function onlinePaymentsEnabled(Business $business): bool
    {
        return $business->isOnlinePaymentsSelfEnabled() && $this->onlinePaymentsPlatformEnabled;
    }

    /** Business::canAcceptOnlinePayments: a Stripe-fiók fogadhat pénzt, és az online fizetés nincs kikapcsolva. */
    public function canAcceptOnlinePayments(Business $business): bool
    {
        return $this->onlinePaymentsEnabled($business)
            && ($business->getStripeAccountId() ?? '') !== ''
            && $business->isStripeChargesEnabled();
    }
}
