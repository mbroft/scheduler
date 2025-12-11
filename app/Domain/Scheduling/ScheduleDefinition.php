<?php
declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Jobs\CleanupTempFilesJob;

final class ScheduleDefinition
{
    public static function define(SchedulerInterface $scheduler): void
    {
        // Example job – clean temp files every hour
        $scheduler->register(
            new ScheduledJob(
                name: 'cleanup-temp-files',
                cronExpression: '0 * * * *', // every hour
                job: new CleanupTempFilesJob(),
                description: 'Cleans up temporary files.',
                mutexKey: 'job:cleanup-temp-files',
                mutexTtlSeconds: 3600,
            )
        );

        // Additional jobs can be registered here...
    }
}
