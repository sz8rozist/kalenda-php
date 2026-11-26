<?php

declare(strict_types=1);

namespace App\Scheduling;

use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class RunScheduledTaskHandler
{
    public function __construct(private readonly ScheduledTasks $tasks, private readonly LoggerInterface $logger)
    {
    }

    public function __invoke(RunScheduledTask $message): void
    {
        try {
            $count = $this->tasks->run($message->name);
            if ($count > 0) {
                $this->logger->info('Ütemezett feladat: {task} – {count} elem', ['task' => $message->name, 'count' => $count]);
            }
        } catch (\Throwable $e) {
            // Egy feladat hibája nem akaszthatja meg a többit; a következő futás újra próbálja.
            $this->logger->error('Ütemezett feladat sikertelen: {task}: {msg}', ['task' => $message->name, 'msg' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
