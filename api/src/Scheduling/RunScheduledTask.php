<?php

declare(strict_types=1);

namespace App\Scheduling;

/** Egy ütemezett feladat futtatási kérése (a Scheduler küldi, a {@see RunScheduledTaskHandler} hajtja végre). */
final class RunScheduledTask
{
    public function __construct(public readonly string $name)
    {
    }
}
