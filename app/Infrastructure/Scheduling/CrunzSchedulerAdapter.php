<?php
declare(strict_types=1);

namespace App\Infrastructure\Scheduling;

use App\Domain\Scheduling\MutexInterface;
use App\Domain\Scheduling\ScheduledJob;
use App\Domain\Scheduling\SchedulerInterface;
use Crunz\Schedule;

/**
 * Adapter over Crunz scheduler.
 *
 * Responsibility:
 *  - translate domain ScheduledJob to Crunz Schedule task
 *  - wrap execution with custom MutexInterface
 */
final class CrunzSchedulerAdapter implements SchedulerInterface
{
    private Schedule $schedule;

    public function __construct(
        private MutexInterface $mutex,
    ) {
        $this->schedule = new Schedule();
    }

    public function register(ScheduledJob $job): void
    {
        $callback = function () use ($job): void {
            $mutexKey = $job->mutexKey ?? $job->name;

            if (!$this->mutex->acquire($mutexKey, $job->mutexTtlSeconds)) {
                return;
            }

            try {
                $job->job->execute();
            } finally {
                $this->mutex->release($mutexKey);
            }
        };

        $event = $this->schedule->run($callback);
        $event->cron($job->cronExpression);

        if ($job->description !== null) {
            $event->description($job->description);
        }
    }

    /**
     * Expose underlying Schedule if needed by Crunz integration layer.
     */
    public function getSchedule(): Schedule
    {
        return $this->schedule;
    }
}
