<?php

declare(strict_types=1);

namespace App\PublicBooking;

use App\Business\BusinessMapper;
use App\Business\Deposits;
use App\Entity\Business;
use App\Http\ApiException;
use App\Media\MediaService;
use App\Offering\ServiceRepository;
use App\Repository\BusinessRepository;
use App\Staff\StaffRepository;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** A nyilvános foglalási oldal vállalkozása ({business:slug}) és adatai (PublicBusinessResource). */
final class PublicBusinesses
{
    public function __construct(
        private readonly BusinessRepository $businesses,
        private readonly ServiceRepository $services,
        private readonly StaffRepository $staff,
        private readonly Connection $db,
        private readonly Plans $plans,
        private readonly BusinessMapper $businessMapper,
        private readonly Deposits $deposits,
        #[Autowire('%app.stripe_feature_enabled%')] private readonly bool $stripeFeatureEnabled,
    ) {
    }

    /** A slug szerinti, aktív vállalkozás – különben 404. */
    public function activeBySlug(string $slug): Business
    {
        $business = $this->businesses->findOneBy(['slug' => $slug])
            ?? throw ApiException::notFound(sprintf('No query results for model [App\\Models\\Business] %s', $slug));
        if (!$business->isActive()) {
            throw ApiException::notFound('Ez a vállalkozás nem elérhető.');
        }
        if ($this->plans->isLocked((int) $business->getId())) {
            throw ApiException::notFound('Ez a vállalkozás jelenleg nem fogad online foglalásokat.');
        }

        return $business;
    }

    /**
     * Csak a foglaláshoz szükséges, publikus mezők (a tulajdonosi nézettel ellentétben).
     *
     * Átmeneti: a bérletek (`pass_types`) a 4. fázisban töltődnek fel; a csoportos alkalmak és bérlés a 2b-ben.
     *
     * @return array<string, mixed>
     */
    public function build(Business $business): array
    {
        $id = (int) $business->getId();
        $activeServices = array_values(array_filter(
            $this->services->forBusiness($id),
            static fn (array $s) => $s['is_active'] && !$s['is_group'] && !$s['is_rental'],
        ));
        $activeServiceIds = array_map(static fn (array $s) => (int) $s['id'], $activeServices);

        $serviceRows = array_map(fn (array $s) => [
            'id' => (int) $s['id'],
            'name' => $s['name'],
            'description' => $s['description'],
            'duration_minutes' => (int) $s['duration_minutes'],
            'price_huf' => $s['price_huf'] === null ? null : (int) $s['price_huf'],
            'color' => $s['color'],
            // A szolgáltatásra érvényes fizetési mód: a saját beállítása, ennek hiányában a vállalkozásé.
            'requires_payment' => $this->deposits->requiresPayment($business, $s),
            'deposit_type' => $this->deposits->effectiveType($business, $s),
            'deposit_percentage' => $this->deposits->effectivePercentage($business, $s),
            'deposit_label' => $this->deposits->label($business, $s),
            'image_url' => MediaService::url($s['image_path'] ?? null),
        ], $activeServices);

        $people = array_values(array_filter(
            $this->staff->forBusiness($id),
            static fn (array $s) => $s['is_active'] && $s['kind'] !== 'resource',
        ));
        $serviceIdsByStaff = $this->staff->serviceIds(array_map(static fn (array $s) => (int) $s['id'], $people));
        $staffRows = array_map(static fn (array $s) => [
            'id' => (int) $s['id'],
            'name' => $s['name'],
            'bio' => $s['bio'],
            'color' => $s['color'],
            'service_ids' => array_values(array_intersect($serviceIdsByStaff[(int) $s['id']] ?? [], $activeServiceIds)),
            'photo_url' => MediaService::url($s['photo_path'] ?? null),
        ], $people);

        // Szolgáltatásonként választható kiegészítők (service_id => lista).
        $addonsByService = [];
        if ($this->plans->hasFeature($id, 'addons')) {
            $rows = $this->db->fetchAllAssociative(
                'SELECT l.service_id, a.* FROM service_addons a JOIN service_addon_service l ON l.service_addon_id = a.id
                 WHERE a.business_id = ? AND a.is_active = 1 ORDER BY a.name, l.service_id',
                [$id],
            );
            foreach ($rows as $a) {
                $addonsByService[(string) (int) $a['service_id']][] = [
                    'service_id' => (int) $a['service_id'],
                    'id' => (int) $a['id'],
                    'name' => $a['name'],
                    'description' => $a['description'],
                    'price_huf' => (int) $a['price_huf'],
                    'duration_minutes' => (int) $a['duration_minutes'],
                ];
            }
        }

        // Bérlet- / utalvány-konstrukciók: csak online vásárlásra kínáljuk, ezért a Stripe-funkció és az aktív konstrukció kell.
        $passTypes = [];
        if ($this->stripeFeatureEnabled) {
            foreach ($this->db->fetchAllAssociative('SELECT * FROM pass_types WHERE business_id = ? AND is_active = 1 ORDER BY kind ASC, price_huf ASC', [$id]) as $t) {
                $passTypes[] = [
                    'id' => (int) $t['id'], 'kind' => $t['kind'], 'name' => $t['name'],
                    'service_name' => $t['service_id'] === null ? null : ($this->db->fetchOne('SELECT name FROM services WHERE id = ?', [$t['service_id']]) ?: null),
                    'sessions_count' => $t['sessions_count'] === null ? null : (int) $t['sessions_count'],
                    'value_huf' => $t['value_huf'] === null ? null : (int) $t['value_huf'],
                    'price_huf' => (int) $t['price_huf'], 'validity_days' => (int) $t['validity_days'],
                ];
            }
        }

        $hours = array_map(static fn (array $h) => [
            'day_of_week' => (int) $h['day_of_week'],
            'closed' => (bool) $h['is_closed'],
            'open_at' => $h['is_closed'] ? null : substr((string) $h['open_at'], 0, 5),
            'close_at' => $h['is_closed'] ? null : substr((string) $h['close_at'], 0, 5),
        ], $this->db->fetchAllAssociative('SELECT * FROM business_hours WHERE business_id = ? ORDER BY day_of_week', [$id]));

        $images = $this->db->fetchAssociative('SELECT logo_path, cover_path, extra_info FROM businesses WHERE id = ?', [$id]) ?: [];

        return [
            'name' => $business->getName(),
            'slug' => $business->getSlug(),
            'description' => $business->getDescription(),
            'address' => $business->getAddress(),
            'city' => $business->getCity(),
            'phone' => $business->getPhone(),
            'email' => $business->getEmail(),
            'timezone' => $business->getTimezone(),
            'is_solo' => $business->isSolo(),
            'booking_url' => $this->businessMapper->bookingUrl($business),
            'logo_url' => MediaService::url($images['logo_path'] ?? null),
            'cover_url' => MediaService::url($images['cover_path'] ?? null),
            'extra_info' => $images['extra_info'] ?? null,
            'opening_hours' => $hours,
            'services' => $serviceRows,
            'staff' => $staffRows,
            'addons_by_service' => (object) $addonsByService,
            'has_group_sessions' => $business->isGroupSessionsEnabled() && $this->plans->hasFeature($id, 'group_sessions'),
            'has_rentals' => $business->isRentalsEnabled() && $this->plans->hasFeature($id, 'rentals'),
            'has_waitlist' => $this->plans->hasFeature($id, 'waitlist'),
            'has_campaigns' => $this->plans->hasFeature($id, 'campaigns'),
            'has_passes' => $passTypes !== [],
            'pass_types' => $passTypes,
            'payment_policy' => [
                'requires_payment' => $this->deposits->businessRequiresPayment($business),
                'deposit_type' => $business->getDepositType(),
                'deposit_percentage' => $business->getDepositPercentage(),
                'deposit_label' => $this->deposits->businessLabel($business),
                'refund_policy_text' => Deposits::refundPolicyText($business),
            ],
            'cancellation_policy' => [
                'deadline_hours' => $business->getCancellationDeadlineHours(),
                'allow_reschedule' => $business->isAllowCustomerReschedule(),
            ],
        ];
    }
}
