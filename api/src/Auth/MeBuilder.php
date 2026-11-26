<?php

declare(strict_types=1);

namespace App\Auth;

use App\Entity\User;
use App\Http\ApiDates;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A bejelentkezett felhasználó és a kliens indulásához szükséges kontextus (a Laravel MeResource / Java MeMapper
 * megfelelője). A kulcsok snake_case-ek.
 *
 * Átmeneti: a vállalkozás / munkatárs adatai közvetlen lekérdezéssel jönnek, amíg a 2–3. fázis meg nem hozza az entitásokat.
 */
final class MeBuilder
{
    public function __construct(
        private readonly Connection $db,
        private readonly Plans $plans,
        #[Autowire('%app.stripe_feature_enabled%')] private readonly bool $stripeEnabled,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(User $user): array
    {
        $staff = $this->staff((int) $user->getId());
        // Alkalmazottnak nincs saját vállalkozása a felületen.
        $business = $staff === null ? $this->business((int) $user->getId()) : null;

        // Hová kerüljön a kliens belépés után.
        $home = $staff !== null ? 'staff'
            : ($business !== null ? 'business'
            : ($user->isAdmin() ? 'admin' : 'setup'));

        return [
            'id' => $user->getId(),
            'name' => $user->getName(),
            'email' => $user->getEmail(),
            'email_verified_at' => ApiDates::utc($user->getEmailVerifiedAt()),
            'created_at' => ApiDates::utc($user->getCreatedAt()),
            'roles' => [
                'admin' => $user->isAdmin(),
                'staff' => $staff !== null,
                'business_owner' => $business !== null,
            ],
            'home' => $home,
            'business' => $business,
            'staff' => $staff,
            'features' => ['stripe' => $this->stripeEnabled],
        ];
    }

    /** @return array<string, mixed>|null */
    private function staff(int $userId): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT s.id, s.name, s.business_id, b.name AS business_name FROM staff s
             LEFT JOIN businesses b ON b.id = s.business_id WHERE s.user_id = ? ORDER BY s.id LIMIT 1',
            [$userId],
        );

        return $row === false ? null : [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'business' => ['id' => (int) $row['business_id'], 'name' => $row['business_name'] ?? ''],
        ];
    }

    /** @return array<string, mixed>|null */
    private function business(int $userId): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT id, name, slug, city, is_solo FROM businesses WHERE user_id = ? ORDER BY id LIMIT 1',
            [$userId],
        );
        if ($row === false) {
            return null;
        }

        $plan = $this->plans->planKey((int) $row['id']);

        return [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'slug' => $row['slug'],
            'city' => $row['city'],
            'is_solo' => (bool) $row['is_solo'],
            'plan' => $plan,
            'plan_features' => $this->plans->features($plan),
        ];
    }
}
