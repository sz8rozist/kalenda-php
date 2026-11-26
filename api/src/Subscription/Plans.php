<?php

declare(strict_types=1);

namespace App\Subscription;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * A csomagok és limitjeik (a Java `Plans` / Laravel SubscriptionService::plans() átirata), és hogy egy vállalkozás
 * melyiken van. A limitek: szám (-1 = korlátlan) vagy logikai érték.
 */
final class Plans
{
    /** A próbaidő hossza napokban. */
    public const TRIAL_DAYS = 14;

    /** A funkciók sorrendje a JSON-válaszokban. */
    private const FLAGS = [
        'email_notifications', 'analytics', 'priority_support',
        'waitlist', 'no_show_protection', 'crm', 'calendar_sync', 'embed_widget', 'reviews', 'passes', 'own_invoicing',
        'inventory', 'expenses', 'standalone_invoicing', 'timesheet', 'register', 'purchasing', 'accounting_report',
        'loyalty', 'campaigns', 'addons', 'cashflow', 'activity_log', 'group_sessions', 'rentals',
    ];

    private const BASIC = [
        'email_notifications', 'analytics', 'waitlist', 'no_show_protection', 'crm', 'calendar_sync',
        'addons', 'expenses', 'register', 'own_invoicing', 'group_sessions', 'rentals',
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        #[Autowire('%app.stripe_feature_enabled%')] private readonly bool $billingLive,
    ) {
    }

    /**
     * Egy csomag limitjei. Ismeretlen kulcs (pl. "expired"): se funkció, se hely.
     *
     * @return array<string, int|bool>
     */
    public static function limits(string $key): array
    {
        [$staff, $services, $perMonth, $enabled] = match ($key) {
            // Próbaidő: a teljes (Professional) funkciókészlet, ingyen, a lejáratig.
            'trial', 'professional' => [-1, -1, -1, self::FLAGS],
            'basic' => [5, 15, -1, self::BASIC],
            default => [0, 0, 0, []],
        };

        $limits = ['staff' => $staff, 'services' => $services, 'appointments_per_month' => $perMonth];
        foreach (self::FLAGS as $flag) {
            $limits[$flag] = in_array($flag, $enabled, true);
        }

        return $limits;
    }

    /**
     * A felületnek küldött limitek (Business::plan_features). Amíg nincs élesítve a fizetés, minden funkció nyitott –
     * zárolva jelezni félrevezető lenne.
     *
     * @return array<string, int|bool>
     */
    public function features(string $planKey): array
    {
        $limits = self::limits($planKey);
        if ($this->billingLive) {
            return $limits;
        }

        return array_map(static fn (int|bool $v) => is_bool($v) ? true : $v, $limits);
    }

    /** @var array<string, string> */
    private const NAMES = ['trial' => 'Próbaidő', 'basic' => 'Basic', 'professional' => 'Professional', 'expired' => 'Lejárt'];

    public static function name(string $key): string
    {
        return self::NAMES[$key] ?? $key;
    }

    /** A legolcsóbb csomag kulcsa, amelyben a funkció benne van (null: egyikben sem). */
    public static function cheapestPlanWith(string $feature): ?string
    {
        foreach (['basic', 'professional'] as $key) {
            $limit = self::limits($key)[$feature] ?? false;
            if ($limit === true || (is_int($limit) && $limit !== 0)) {
                return $key;
            }
        }

        return null;
    }

    /** Business::hasFeature – a csomag tartalmazza-e a funkciót; amíg nincs élesítve a fizetés, minden nyitva. */
    public function hasFeature(int $businessId, string $feature): bool
    {
        if (!$this->billingLive) {
            return true;
        }
        $limit = self::limits($this->planKey($businessId))[$feature] ?? false;

        return $limit === true || (is_int($limit) && $limit !== 0);
    }

    /** A legutóbbi aktív előfizetés sora (plan, status, trial_ends_at), vagy null. @return array<string, mixed>|null */
    public function subscription(int $businessId): ?array
    {
        $row = $this->db->fetchAssociative(
            "SELECT plan, status, trial_ends_at FROM subscriptions WHERE business_id = ? AND status = 'active' ORDER BY created_at DESC, id DESC LIMIT 1",
            [$businessId],
        );

        return $row === false ? null : $row;
    }

    /** A próbaidő hátralévő napjai (a mai nappal együtt); csak aktív próbaidőnél, különben null. */
    public function trialDaysLeft(?array $subscription): ?int
    {
        if ($subscription === null || $subscription['plan'] !== 'trial' || $subscription['trial_ends_at'] === null) {
            return null;
        }
        $today = new \DateTimeImmutable($this->clock->now()->format('Y-m-d'));
        $end = new \DateTimeImmutable((string) $subscription['trial_ends_at']);

        return max(0, (int) $today->diff($end)->format('%r%a') + 1);
    }

    /** Le van-e zárva a fiók (lejárt próbaidő vagy megszűnt előfizetés)? Amíg nincs élesítve a fizetés, sosem. */
    public function isLocked(int $businessId): bool
    {
        return $this->billingLive && $this->planKey($businessId) === 'expired';
    }

    /**
     * A vállalkozás érvényes csomagja: a legutóbbi aktív előfizetésé. Ha ez a próbaidő, és lejárt, vagy nincs aktív
     * előfizetés (lemondott, nem fizetett), akkor "expired".
     */
    public function planKey(int $businessId): string
    {
        $row = $this->db->fetchAssociative(
            "SELECT plan, trial_ends_at FROM subscriptions WHERE business_id = ? AND status = 'active' ORDER BY created_at DESC, id DESC LIMIT 1",
            [$businessId],
        );
        if ($row === false) {
            return 'expired';
        }
        if ($row['plan'] !== 'trial') {
            return (string) $row['plan'];
        }

        $today = $this->clock->now()->format('Y-m-d');

        return $row['trial_ends_at'] !== null && $row['trial_ends_at'] >= $today ? 'trial' : 'expired';
    }
}
