<?php

declare(strict_types=1);

namespace App;

use App\Scheduling\RunScheduledTask;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/** Az ütemezett feladatok időzítése (Europe/Budapest, a Java `@Scheduled` cron-jaival egyezően). Futtatás: `messenger:consume scheduler_default`. */
#[AsSchedule]
class Schedule implements ScheduleProviderInterface
{
    private const TZ = 'Europe/Budapest';

    public function __construct(
        private CacheInterface $cache,
    ) {
    }

    public function getSchedule(): SymfonySchedule
    {
        $tz = new \DateTimeZone(self::TZ);
        $task = static fn (string $cron, string $name): RecurringMessage => RecurringMessage::cron($cron, new RunScheduledTask($name), $tz);

        return (new SymfonySchedule())
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true)
            ->add(
                $task('*/15 * * * *', 'send-appointment-reminders'),
                $task('0 * * * *', 'complete-past-appointments'),
                $task('*/15 * * * *', 'expire-unpaid-appointments'),
                $task('*/15 * * * *', 'send-review-requests'),
                $task('* * * * *', 'expire-waitlist-offers'),
                $task('0 1 * * *', 'generate-recurring-expenses'),
                $task('*/30 * * * *', 'notify-stale-open-shifts'),
                $task('30 3 * * *', 'prune-activity-logs'),
                $task('30 7 * * *', 'send-daily-summaries'),
                $task('0 9 * * *', 'send-invoice-payment-reminders'),
                $task('30 8 * * *', 'notify-missing-documents'),
            );
    }
}
