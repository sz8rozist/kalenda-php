<?php

declare(strict_types=1);

namespace App\Scheduling;

use App\Booking\AppointmentMails;
use App\Booking\AppointmentRepository;
use App\Booking\AppointmentStatusChanged;
use App\Inventory\MaterialUsage;
use App\Loyalty\LoyaltyProgram;
use App\Reviews\ReviewRequests;
use App\Invoicing\MissingDocumentsDigest;
use App\Invoicing\Receivables;
use App\Invoicing\VoucherInvoiceOnComplete;
use App\Push\PushNotifier;
use App\Subscription\Plans;
use App\Timesheet\TimesheetService;
use App\Waitlist\WaitlistOffers;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Az ütemezett feladatok (a Java ScheduledTasks / a régi Laravel `schedule:run` tükre). Az időzítést a {@see KalendaSchedule} adja;
 * kézzel is futtathatók: `php bin/console app:schedule:run <feladat>`. Minden feladat idempotens, hiba esetén a következő futás
 * újra próbálja. Átmeneti: a fizetési emlékeztető levél, a hiányzó bizonylatok összefoglalója és a napi push a megfelelő modulokkal
 * (számlázás 2. kör, mobil-API) együtt kerül ide.
 */
final class ScheduledTasks
{
    /** @var list<string> */
    public const NAMES = [
        'send-appointment-reminders', 'complete-past-appointments', 'expire-unpaid-appointments', 'send-review-requests',
        'expire-waitlist-offers', 'generate-recurring-expenses', 'notify-stale-open-shifts', 'prune-activity-logs', 'send-daily-summaries',
        'send-invoice-payment-reminders', 'notify-missing-documents',
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly AppointmentRepository $appointments,
        private readonly AppointmentMails $mails,
        private readonly ReviewRequests $reviews,
        private readonly WaitlistOffers $waitlist,
        private readonly MaterialUsage $materials,
        private readonly LoyaltyProgram $loyalty,
        private readonly TimesheetService $timesheet,
        private readonly Plans $plans,
        private readonly PushNotifier $push,
        private readonly Receivables $receivables,
        private readonly MissingDocumentsDigest $missingDocuments,
        private readonly VoucherInvoiceOnComplete $vouchers,
        private readonly EventDispatcherInterface $events,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Egy feladat futtatása név szerint; a visszatérés az érintett elemek száma. */
    public function run(string $name): int
    {
        return match ($name) {
            'send-appointment-reminders' => $this->sendReminders(),
            'complete-past-appointments' => $this->completePastAppointments(),
            'expire-unpaid-appointments' => $this->expireUnpaidAppointments(),
            'send-review-requests' => $this->sendReviewRequests(),
            'expire-waitlist-offers' => $this->expireWaitlistOffers(),
            'generate-recurring-expenses' => $this->generateRecurringExpenses(),
            'notify-stale-open-shifts' => $this->timesheet->notifyStaleOpenShifts(),
            'prune-activity-logs' => $this->pruneActivityLogs(),
            'send-daily-summaries' => $this->sendDailySummaries(),
            'send-invoice-payment-reminders' => $this->receivables->sendDueReminders(),
            'notify-missing-documents' => $this->missingDocuments->sendDigest(),
            default => throw new \InvalidArgumentException('Ismeretlen feladat: ' . $name),
        };
    }

    /**
     * 15 percenként: minden foglalás, ami a következő 15 perces ablakban éri el a „24 óra múlva kezdődik” állapotot – így az e-mail
     * kb. 24 órával (±15 perc) az időpont előtt megy ki. Foglalásonként egyszer (a `notifications` táblában a sent bejegyzés az őr).
     */
    public function sendReminders(): int
    {
        $from = $this->clock->now()->modify('+24 hours');
        $rows = $this->db->fetchAllAssociative(
            "SELECT a.* FROM appointments a
             WHERE a.starts_at >= ? AND a.starts_at <= ? AND a.status IN ('pending', 'confirmed')
               AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.appointment_id = a.id AND n.type = 'reminder' AND n.channel = 'email' AND n.status = 'sent')",
            [$from->format('Y-m-d H:i:s'), $from->modify('+15 minutes')->format('Y-m-d H:i:s')],
        );
        $sent = 0;
        foreach ($rows as $appointment) {
            $customer = $appointment['customer_id'] === null ? false : $this->db->fetchAssociative('SELECT email FROM customers WHERE id = ?', [$appointment['customer_id']]);
            if ($customer === false || trim((string) ($customer['email'] ?? '')) === '') {
                continue;
            }
            $stamp = $this->stamp();
            $this->db->insert('notifications', [
                'uuid' => Uuid::v4()->toRfc4122(), 'appointment_id' => $appointment['id'], 'channel' => 'email', 'type' => 'reminder', 'status' => 'pending',
                'recipient' => $customer['email'], 'message' => 'Emlékeztető – ' . $appointment['starts_at'], 'created_at' => $stamp, 'updated_at' => $stamp,
            ]);
            $id = (int) $this->db->lastInsertId();
            $ok = $this->mails->sendReminder($appointment);
            $this->db->update('notifications', $ok
                ? ['status' => 'sent', 'sent_at' => $this->stamp(), 'updated_at' => $this->stamp()]
                : ['status' => 'failed', 'error_message' => 'A levél küldése sikertelen.', 'updated_at' => $this->stamp()], ['id' => $id]);
            $sent += $ok ? 1 : 0;
        }

        return $sent;
    }

    /**
     * Óránként: a befejezett, megerősített foglalások lezárása. A tömeges update nem süt el eseményt – az anyagfogyást és a
     * hűségpontokat ezért itt kezeljük.
     */
    public function completePastAppointments(): int
    {
        $now = $this->stamp();
        $count = $this->db->executeStatement("UPDATE appointments SET status = 'completed', updated_at = ? WHERE status = 'confirmed' AND ends_at < ?", [$now, $now]);
        $this->materials->consumePending();
        $this->loyalty->awardPending();
        // Az utalvánnyal fedezett, beváltáskor számlázott foglalások bizonylata (a tömeges lezárás nem süt el eseményt).
        $this->vouchers->invoicePending();

        return $count;
    }

    /**
     * 15 percenként: a 30 percnél régebbi, még fizetésre váró foglalások lemondása. Darabonként (nem tömegesen): a státusz-kezelők
     * (várólista-ajánlat stb.) innen tudják, hogy felszabadult egy időpont. Levelet nem küldünk – az ügyfél a fizetést el sem kezdte.
     */
    public function expireUnpaidAppointments(): int
    {
        $cutoff = $this->clock->now()->modify('-30 minutes')->format('Y-m-d H:i:s');
        $rows = $this->db->fetchAllAssociative("SELECT id FROM appointments WHERE payment_status = 'pending' AND status = 'pending' AND created_at < ?", [$cutoff]);
        foreach ($rows as $row) {
            $this->appointments->update((int) $row['id'], ['status' => 'cancelled', 'payment_status' => 'failed'], $this->stamp());
            $this->events->dispatch(new AppointmentStatusChanged((int) $row['id'], 'pending', 'cancelled'));
        }

        return count($rows);
    }

    /**
     * 15 percenként: 3 órával a vége után megy ki a „Milyen volt?” e-mail; a 48 órás alsó korlát a funkció bekapcsolásakor véd (ne
     * árassza el visszamenőleg a régi ügyfeleket). Az értékelés-sor létrehozása az őr (appointment_id egyedi).
     */
    public function sendReviewRequests(): int
    {
        $now = $this->clock->now();
        $sent = 0;
        foreach ($this->reviews->candidates($now->modify('-48 hours'), $now->modify('-3 hours')) as $appointment) {
            if (!$this->plans->hasFeature((int) $appointment['business_id'], 'reviews')) {
                continue;
            }
            try {
                $sent += $this->reviews->request($appointment) ? 1 : 0;
            } catch (\Throwable $e) {
                // Párhuzamos futás: a másik már létrehozta (egyedi appointment_id) – dupla kérés nem mehet ki.
                $this->logger->info('Értékelés-kérés kihagyva (foglalás {id}): {msg}', ['id' => $appointment['id'], 'msg' => $e->getMessage()]);
            }
        }

        return $sent;
    }

    public function expireWaitlistOffers(): int
    {
        $this->waitlist->expireStaleOffers();

        return 0;
    }

    /**
     * Naponta: az ismétlődő (havi) kiadások felvétele. A klón viszi tovább a láncot a saját next_occurrence_at-jével, az eredeti sor
     * „sablonként” megáll.
     */
    public function generateRecurringExpenses(): int
    {
        $rows = $this->db->fetchAllAssociative('SELECT * FROM expenses WHERE is_recurring = 1 AND next_occurrence_at IS NOT NULL AND next_occurrence_at <= ?', [$this->clock->now()->format('Y-m-d')]);

        return $this->db->transactional(function () use ($rows): int {
            foreach ($rows as $e) {
                $next = new \DateTimeImmutable($e['next_occurrence_at']);
                $this->db->insert('expenses', [
                    'business_id' => $e['business_id'], 'category' => $e['category'], 'amount_huf' => $e['amount_huf'], 'expense_date' => $next->format('Y-m-d'),
                    'vendor' => $e['vendor'], 'is_recurring' => 1, 'recurrence_interval' => 'monthly',
                    'next_occurrence_at' => self::addMonthNoOverflow($next)->format('Y-m-d'), 'created_at' => $this->stamp(), 'updated_at' => $this->stamp(),
                ]);
                $this->db->update('expenses', ['is_recurring' => 0, 'next_occurrence_at' => null, 'updated_at' => $this->stamp()], ['id' => $e['id']]);
            }

            return count($rows);
        });
    }

    /**
     * Naponta reggel: push a vállalkozónak, hány nyitott időpontja van aznap és mikor kezdődik az első (ahol a vállalkozás nem
     * kapcsolta ki: `daily_summary_push`). Az érintett vállalkozások számát adja.
     */
    public function sendDailySummaries(): int
    {
        $from = $this->clock->now()->format('Y-m-d 00:00:00');
        $to = $this->clock->now()->modify('+1 day')->format('Y-m-d 00:00:00');
        $rows = $this->db->fetchAllAssociative(
            "SELECT a.business_id, COUNT(*) AS cnt, MIN(a.starts_at) AS first_at, b.name, b.user_id FROM appointments a JOIN businesses b ON b.id = a.business_id
             WHERE a.starts_at >= ? AND a.starts_at < ? AND a.status IN ('pending', 'confirmed') AND b.daily_summary_push = 1 AND b.user_id IS NOT NULL
             GROUP BY a.business_id, b.name, b.user_id",
            [$from, $to],
        );
        foreach ($rows as $r) {
            $this->push->toUsers([(int) $r['user_id']], 'Mai napod – ' . $r['name'], $r['cnt'] . ' időpontod van ma, az első ' . substr((string) $r['first_at'], 11, 5) . '-kor kezdődik.', [
                'type' => 'daily_summary', 'business_id' => (string) $r['business_id'],
            ]);
        }

        return count($rows);
    }

    /** Tevékenységnapló: az egy évnél régebbi bejegyzések törlése. */
    public function pruneActivityLogs(): int
    {
        return (int) $this->db->executeStatement('DELETE FROM activity_logs WHERE created_at < ?', [$this->clock->now()->modify('-365 days')->format('Y-m-d H:i:s')]);
    }

    /** Carbon addMonthNoOverflow: január 31. + 1 hónap = február utolsó napja. */
    private static function addMonthNoOverflow(\DateTimeImmutable $date): \DateTimeImmutable
    {
        $first = $date->modify('first day of next month');
        $day = min((int) $date->format('j'), (int) $first->format('t'));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day);
    }

    private function stamp(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
