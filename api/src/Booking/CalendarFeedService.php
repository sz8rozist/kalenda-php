<?php

declare(strict_types=1);

namespace App\Booking;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Feliratkozható naptár-feed (.ics) a vállalkozás vagy egy munkatárs foglalásaiból. A hosszú, véletlen token a hitelesítés: a
 * naptárkliens (Google / Apple / Outlook) bejelentkezés nélkül kéri le, a token újragenerálásával az addigi link érvényét veszti.
 */
final class CalendarFeedService
{
    private const PAST_DAYS = 30;
    private const FUTURE_DAYS = 180;

    public function __construct(
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly AppointmentContextLoader $loader,
        private readonly CalendarInvites $invites,
        #[Autowire('%env(DEFAULT_URI)%')] private readonly string $appUrl,
    ) {
    }

    /** A teljes vállalkozás feedje; null, ha a token ismeretlen. */
    public function businessFeed(string $token): ?string
    {
        $business = $token === '' ? false : $this->db->fetchAssociative('SELECT * FROM businesses WHERE calendar_feed_token = ?', [$token]);
        if ($business === false) {
            return null;
        }

        return $this->build($business, null);
    }

    /** Egy munkatárs feedje; null, ha a token ismeretlen. */
    public function staffFeed(string $token): ?string
    {
        $staff = $token === '' ? false : $this->db->fetchAssociative('SELECT * FROM staff WHERE calendar_feed_token = ?', [$token]);
        if ($staff === false) {
            return null;
        }
        $business = $this->db->fetchAssociative('SELECT * FROM businesses WHERE id = ?', [$staff['business_id']]);

        return $business === false ? null : $this->build($business, $staff);
    }

    /** A feed URL-je (a tokent szükség esetén létrehozza). */
    public function businessUrl(int $businessId): string
    {
        return $this->url('business', $this->ensureToken('businesses', $businessId));
    }

    public function staffUrl(int $staffId): string
    {
        return $this->url('staff', $this->ensureToken('staff', $staffId));
    }

    /** Új token: a korábbi link megszűnik. */
    public function regenerateBusiness(int $businessId): string
    {
        return $this->url('business', $this->regenerate('businesses', $businessId));
    }

    public function regenerateStaff(int $staffId): string
    {
        return $this->url('staff', $this->regenerate('staff', $staffId));
    }

    /**
     * @param array<string, mixed>      $business
     * @param array<string, mixed>|null $staff    null = az egész vállalkozás
     */
    private function build(array $business, ?array $staff): string
    {
        $now = $this->clock->now();
        $from = $now->modify('-' . self::PAST_DAYS . ' days');
        $to = $now->modify('+' . self::FUTURE_DAYS . ' days');
        $params = [$business['id'], $from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')];
        $sql = "SELECT * FROM appointments WHERE business_id = ? AND status IN ('pending','confirmed','completed') AND starts_at >= ? AND starts_at <= ?";
        if ($staff !== null) {
            $sql .= ' AND staff_id = ?';
            $params[] = $staff['id'];
        }
        $contexts = array_map($this->loader->load(...), $this->db->fetchAllAssociative($sql . ' ORDER BY starts_at', $params));

        $leaveParams = [$business['id'], $from->format('Y-m-d'), $to->format('Y-m-d')];
        $leaveSql = 'SELECT * FROM leaves WHERE business_id = ? AND date_to >= ? AND date_from <= ?';
        if ($staff !== null) {
            // A munkatárs a sajátját és az egész vállalkozás zárvatartását látja.
            $leaveSql .= ' AND (staff_id IS NULL OR staff_id = ?)';
            $leaveParams[] = $staff['id'];
        }
        $leaves = $this->db->fetchAllAssociative($leaveSql . ' ORDER BY date_from', $leaveParams);

        $staffById = [];
        if ($staff === null) {
            foreach ($this->db->fetchAllAssociative('SELECT id, name FROM staff WHERE business_id = ?', [$business['id']]) as $row) {
                $staffById[(int) $row['id']] = $row;
            }
        }
        $timezone = ($business['timezone'] ?? '') === '' ? 'Europe/Budapest' : (string) $business['timezone'];
        $name = $staff !== null ? $business['name'] . ' – ' . $staff['name'] : (string) $business['name'];

        return $this->invites->buildFeed($name, $contexts, $leaves, $staffById, $timezone, $staff === null);
    }

    private function ensureToken(string $table, int $id): string
    {
        $token = $this->db->fetchOne("SELECT calendar_feed_token FROM {$table} WHERE id = ?", [$id]);

        return is_string($token) && $token !== '' ? $token : $this->regenerate($table, $id);
    }

    private function regenerate(string $table, int $id): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $token = '';
        for ($i = 0; $i < 64; ++$i) {
            $token .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $this->db->update($table, ['calendar_feed_token' => $token], ['id' => $id]);

        return $token;
    }

    private function url(string $kind, string $token): string
    {
        return rtrim($this->appUrl, '/') . '/calendar-feed/' . $kind . '/' . $token . '.ics';
    }
}
