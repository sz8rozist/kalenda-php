<?php

declare(strict_types=1);

namespace App\Customers;

use App\Business\BusinessAccess;
use App\Dto\Request\CustomerProfileRequest;
use App\Entity\Business;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Subscription\Plans;
use Psr\Clock\ClockInterface;

/**
 * Ügyféltörzs (mini-CRM, csomag: crm). Csak azok az ügyfelek, akiknek volt foglalásuk ennél a vállalkozásnál – idegen ügyfél
 * ID-találgatással se érhető el (404).
 */
final class CustomerService
{
    private const APPOINTMENTS_PER_PAGE = 20;

    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly CustomerProfiles $profiles,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, mixed> */
    public function list(int $businessId, ?string $search, int $page, int $size): array
    {
        $business = $this->authorize($businessId);
        $size = max(1, min(100, $size));
        $page = max(0, $page);
        $term = $search === null || trim($search) === '' ? null : trim($search);
        $result = $this->customers->search($businessId, $this->clock->now()->format('Y-m-d H:i:s'), $term, $size, $page * $size);

        return [
            'customers' => [
                'content' => array_map(static fn (array $r) => [
                    'id' => (int) $r['id'], 'name' => $r['name'], 'email' => $r['email'], 'phone' => $r['phone'],
                    'total_count' => (int) $r['total_count'], 'completed_count' => (int) $r['completed_count'],
                    'no_show_count' => (int) $r['no_show_count'], 'cancelled_count' => (int) $r['cancelled_count'],
                    'upcoming_count' => (int) $r['upcoming_count'], 'total_spent_huf' => (int) $r['total_spent'],
                    'last_visit_at' => $r['last_visit_at'] === null ? null : ApiDates::local(new \DateTimeImmutable($r['last_visit_at'])),
                ], $result['rows']),
                'page' => self::page($size, $page, $result['total']),
            ],
            'no_show_threshold' => $business->getNoShowThreshold(),
        ];
    }

    /** @return array<string, mixed> */
    public function show(int $businessId, int $customerId): array
    {
        $business = $this->authorize($businessId);

        return $this->detail($business, $this->customerOf($businessId, $customerId));
    }

    /** Az ügyfél foglalásai ennél a vállalkozásnál, lapozva (legújabb elöl). @return array<string, mixed> */
    public function appointments(int $businessId, int $customerId, int $page): array
    {
        $this->authorize($businessId);
        $this->customerOf($businessId, $customerId);
        $page = max(0, $page);
        $result = $this->customers->appointments($businessId, $customerId, self::APPOINTMENTS_PER_PAGE, $page * self::APPOINTMENTS_PER_PAGE);

        return ['appointments' => [
            'content' => array_map(static fn (array $r) => [
                'id' => (int) $r['id'], 'starts_at' => ApiDates::local(new \DateTimeImmutable($r['starts_at'])), 'status' => $r['status'],
                'service_name' => $r['service_name'], 'staff_name' => $r['staff_name'],
                'price_huf' => $r['price_huf'] === null ? null : (int) $r['price_huf'], 'notes' => $r['notes'],
            ], $result['rows']),
            'page' => self::page(self::APPOINTMENTS_PER_PAGE, $page, $result['total']),
        ]];
    }

    /**
     * Csak a megadott mezők változnak; a szövegek üres értékkel törölhetők. A számlázási cím mezői együtt kötelezők.
     *
     * @param list<string> $present
     *
     * @return array<string, mixed>
     */
    public function updateProfile(int $businessId, int $customerId, CustomerProfileRequest $request, array $present): array
    {
        $business = $this->authorize($businessId);
        $customer = $this->customerOf($businessId, $customerId);
        $profile = $this->profiles->profileFor($businessId, $customerId);
        $given = static fn (string $f): bool => in_array($f, $present, true);
        $values = [];

        if ($given('internal_note')) {
            $values['internal_note'] = self::blankToNull($request->internalNote);
        }
        if ($given('deposit_exempt') && $request->depositExempt !== null) {
            $values['deposit_exempt'] = (int) $request->depositExempt;
        }
        $values += $this->billing($profile, $request, $given);

        $this->customers->updateProfile((int) $profile['id'], $values, $this->clock->now()->format('Y-m-d H:i:s'));

        if ($given('marketing_consent') && $request->marketingConsent !== null && $request->marketingConsent !== (bool) $profile['marketing_consent']) {
            $this->profiles->setMarketingConsent($profile, $request->marketingConsent);
        }

        return $this->detail($business, $customer);
    }

    /**
     * A vevő számlázási adatai. A Billingo-partner azonosítója módosításkor elfelejtődik: a következő számla új partnert hoz létre.
     *
     * @param array<string, mixed> $profile
     *
     * @return array<string, mixed>
     */
    private function billing(array $profile, CustomerProfileRequest $request, callable $given): array
    {
        $values = [];
        $changed = false;
        if ($given('billing_post_code') || $given('billing_city') || $given('billing_address')) {
            $post = self::blankToNull($given('billing_post_code') ? $request->billingPostCode : $profile['billing_post_code']);
            $city = self::blankToNull($given('billing_city') ? $request->billingCity : $profile['billing_city']);
            $address = self::blankToNull($given('billing_address') ? $request->billingAddress : $profile['billing_address']);
            if ($post !== null || $city !== null || $address !== null) {
                if ($post === null || mb_strlen($post) < 4) {
                    throw ApiException::field('billing_post_code', 'Add meg az irányítószámot (legalább 4 karakter).');
                }
                if ($city === null || mb_strlen($city) < 2) {
                    throw ApiException::field('billing_city', 'Add meg a várost.');
                }
                if ($address === null || mb_strlen($address) < 2) {
                    throw ApiException::field('billing_address', 'Add meg az utcát és a házszámot.');
                }
            }
            $changed = $changed || $post !== $profile['billing_post_code'] || $city !== $profile['billing_city'] || $address !== $profile['billing_address'];
            $values += ['billing_post_code' => $post, 'billing_city' => $city, 'billing_address' => $address];
        }
        if ($given('billing_tax_number')) {
            $tax = self::blankToNull($request->billingTaxNumber);
            $changed = $changed || $tax !== $profile['billing_tax_number'];
            $values['billing_tax_number'] = $tax;
        }
        if ($given('billing_email')) {
            $email = self::blankToNull($request->billingEmail);
            $changed = $changed || $email !== $profile['billing_email'];
            $values['billing_email'] = $email;
        }
        if ($changed) {
            $values['billingo_partner_id'] = null;
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $customer
     *
     * @return array<string, mixed>
     */
    private function detail(Business $business, array $customer): array
    {
        $businessId = (int) $business->getId();
        $customerId = (int) $customer['id'];
        $profile = $this->profiles->profileFor($businessId, $customerId);
        $stats = $this->customers->stats($businessId, $customerId);

        $loyalty = null;
        $settings = $this->customers->loyaltySettings($businessId);
        if ((bool) ($settings['loyalty_enabled'] ?? false) && $this->plans->hasFeature($businessId, 'loyalty')) {
            $loyalty = [
                'balance' => $this->customers->loyaltyBalance($businessId, $customerId),
                'reward_points' => (int) $settings['loyalty_reward_points'],
                'reward_value_huf' => (int) $settings['loyalty_reward_value_huf'],
                'transactions' => array_map(static fn (array $t) => [
                    'id' => (int) $t['id'], 'points' => (int) $t['points'], 'reason' => $t['reason'], 'note' => $t['note'],
                    'created_at' => $t['created_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($t['created_at'])),
                ], $this->customers->recentLoyalty($businessId, $customerId, 10)),
            ];
        }

        return [
            'customer' => [
                'id' => $customerId, 'name' => $customer['name'], 'email' => $customer['email'], 'phone' => $customer['phone'],
                'created_at' => $customer['created_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($customer['created_at'])),
            ],
            'stats' => [
                'total' => (int) $stats['total'], 'completed' => (int) $stats['completed'], 'no_show' => (int) $stats['no_show'],
                'cancelled' => (int) $stats['cancelled'], 'total_spent_huf' => (int) $stats['spent'],
            ],
            'profile' => [
                'internal_note' => $profile['internal_note'], 'deposit_exempt' => (bool) $profile['deposit_exempt'],
                'marketing_consent' => (bool) $profile['marketing_consent'],
                'marketing_consent_at' => $profile['marketing_consent_at'] === null ? null : substr((string) $profile['marketing_consent_at'], 0, 10),
                'billing_post_code' => $profile['billing_post_code'], 'billing_city' => $profile['billing_city'],
                'billing_address' => $profile['billing_address'], 'billing_tax_number' => $profile['billing_tax_number'],
                'billing_email' => $profile['billing_email'],
            ],
            'has_campaigns' => $this->plans->hasFeature($businessId, 'campaigns'),
            'no_show_protection' => [
                'enabled' => $business->getNoShowThreshold() !== null,
                'threshold' => $business->getNoShowThreshold(),
                'flagged' => $this->profiles->requiresDeposit($business, $customerId),
            ],
            'loyalty' => $loyalty,
        ];
    }

    private function authorize(int $businessId): Business
    {
        $business = $this->access->owned($businessId);
        $this->plans->requireFeature($businessId, 'crm');

        return $business;
    }

    /** @return array<string, mixed> */
    private function customerOf(int $businessId, int $customerId): array
    {
        $customer = $this->customers->findCustomer($customerId);
        if ($customer === null || !$this->customers->hasAppointment($businessId, $customerId)) {
            throw ApiException::notFound('');
        }

        return $customer;
    }

    /** @return array<string, int> */
    private static function page(int $size, int $page, int $total): array
    {
        return ['size' => $size, 'number' => $page, 'totalElements' => $total, 'totalPages' => (int) ceil($total / $size)];
    }

    private static function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
