<?php
declare(strict_types=1);

namespace App\Infrastructure\Scheduling;

use App\Domain\Scheduling\MutexInterface;
use App\Domain\Scheduling\ScheduledJob;
use App\Domain\Scheduling\SchedulerInterface;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Adapter over Laravel scheduler.
 *
 * Responsibility:
 *  - translate domain ScheduledJob to Laravel Schedule event
 *  - wrap execution with custom MutexInterface instead of Laravel's
 *    withoutOverlapping().
 */
final class LaravelSchedulerAdapter implements SchedulerInterface
{
    public function __construct(
        private Schedule $schedule,
        private MutexInterface $mutex,
    ) {}

    public function register(ScheduledJob $job): void
    {
        $callback = function () use ($job): void {
            $mutexKey = $job->mutexKey ?? $job->name;

            if (!$this->mutex->acquire($mutexKey, $job->mutexTtlSeconds)) {
                // Another instance is already running this job.
                return;
            }

            try {
                $job->job->execute();
            } finally {
                $this->mutex->release($mutexKey);
            }
        };

        $event = $this->schedule
            ->call($callback)
            ->cron($job->cronExpression);

        if ($job->description !== null) {
            $event->description($job->description);
        }
    }
}
