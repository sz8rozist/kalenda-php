<?php

declare(strict_types=1);

namespace App\Reviews;

use App\Business\BusinessAccess;
use App\Dto\Request\ReviewSettingsRequest;
use App\Http\ApiDates;
use App\Http\ApiException;
use App\Subscription\Plans;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/** A beérkezett értékelések és a vélemény-gyűjtés beállításai. */
final class ReviewService
{
    public function __construct(
        private readonly Connection $db,
        private readonly BusinessAccess $access,
        private readonly Plans $plans,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{reviews: array{content: list<array<string, mixed>>, page: array<string, int>}, settings: array<string, mixed>, stats: array<string, mixed>}
     */
    public function list(int $businessId, int $page, int $size): array
    {
        $this->access->owned($businessId);
        $size = max(1, min(100, $size));
        $page = max(0, $page);

        $rows = $this->db->fetchAllAssociative(
            'SELECT r.id, r.rating, r.feedback, c.name AS customer_name, s.name AS service_name, st.name AS staff_name, r.submitted_at
             FROM reviews r
             JOIN appointments a ON a.id = r.appointment_id
             JOIN services s ON s.id = a.service_id
             JOIN staff st ON st.id = a.staff_id
             LEFT JOIN customers c ON c.id = r.customer_id
             WHERE r.business_id = ? AND r.rating IS NOT NULL
             ORDER BY r.submitted_at DESC, r.id DESC LIMIT ' . $size . ' OFFSET ' . ($page * $size),
            [$businessId],
        );
        $rated = (int) $this->db->fetchOne('SELECT COUNT(*) FROM reviews WHERE business_id = ? AND rating IS NOT NULL', [$businessId]);

        $distribution = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        foreach ($this->db->fetchAllAssociative('SELECT rating, COUNT(*) AS total FROM reviews WHERE business_id = ? AND rating IS NOT NULL GROUP BY rating', [$businessId]) as $row) {
            $distribution[(int) $row['rating']] = (int) $row['total'];
        }
        $average = $this->db->fetchOne('SELECT AVG(rating) FROM reviews WHERE business_id = ? AND rating IS NOT NULL', [$businessId]);

        return [
            'reviews' => [
                'content' => array_map(static fn (array $r) => [
                    'id' => (int) $r['id'],
                    'rating' => (int) $r['rating'],
                    'feedback' => $r['feedback'],
                    'customer_name' => $r['customer_name'] ?? 'Ismeretlen',
                    'service_name' => $r['service_name'],
                    'staff_name' => $r['staff_name'],
                    'submitted_at' => $r['submitted_at'] === null ? null : ApiDates::utc(new \DateTimeImmutable($r['submitted_at'])),
                ], $rows),
                'page' => ['size' => $size, 'number' => $page, 'totalElements' => $rated, 'totalPages' => (int) ceil($rated / $size)],
            ],
            'settings' => $this->settings($businessId),
            'stats' => [
                'count' => $rated,
                'average' => $average === null || $average === false ? 0 : round((float) $average, 2),
                'requested' => (int) $this->db->fetchOne('SELECT COUNT(*) FROM reviews WHERE business_id = ?', [$businessId]),
                'distribution' => (object) $distribution,
            ],
        ];
    }

    /**
     * A googleReviewUrl: elmaradva változatlan, JSON null-lal törölhető.
     *
     * @param list<string> $present
     *
     * @return array<string, mixed>
     */
    public function updateSettings(int $businessId, ReviewSettingsRequest $request, array $present): array
    {
        $this->access->owned($businessId);

        // Bekapcsolni csomaghoz kötött; kikapcsolni mindig lehet.
        if ($request->reviewsEnabled && !$this->plans->hasFeature($businessId, 'reviews')) {
            $plan = Plans::cheapestPlanWith('reviews');
            throw ApiException::field('reviews_enabled', sprintf('A vélemény-gyűjtés a(z) %s csomagtól érhető el.', $plan !== null ? Plans::name($plan) : 'magasabb'));
        }

        $values = ['reviews_enabled' => (int) $request->reviewsEnabled, 'updated_at' => $this->clock->now()->format('Y-m-d H:i:s')];
        if (in_array('google_review_url', $present, true)) {
            $values['google_review_url'] = $request->googleReviewUrl;
        }
        $this->db->update('businesses', $values, ['id' => $businessId]);

        return $this->settings($businessId);
    }

    /** @return array{reviews_enabled: bool, google_review_url: ?string} */
    private function settings(int $businessId): array
    {
        $row = $this->db->fetchAssociative('SELECT reviews_enabled, google_review_url FROM businesses WHERE id = ?', [$businessId]) ?: [];

        return ['reviews_enabled' => (bool) ($row['reviews_enabled'] ?? false), 'google_review_url' => $row['google_review_url'] ?? null];
    }
}
