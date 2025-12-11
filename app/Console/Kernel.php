<?php
declare(strict_types=1);

namespace App\Console;

use App\Domain\Scheduling\ScheduleDefinition;
use App\Domain\Scheduling\SchedulerInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

final class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void
    {
        /** @var SchedulerInterface $scheduler */
        $scheduler = app(SchedulerInterface::class);

        ScheduleDefinition::define($scheduler);
    }

    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        if (\function_exists('base_path')) {
            require \base_path('routes/console.php');
        }
    }
}
