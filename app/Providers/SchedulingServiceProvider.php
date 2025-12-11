<?php
declare(strict_types=1);

namespace App\Providers;

use App\Domain\Scheduling\MutexInterface;
use App\Domain\Scheduling\SchedulerInterface;
use App\Infrastructure\Mutex\InMemoryMutex;
use App\Infrastructure\Scheduling\LaravelSchedulerAdapter;
// use App\Infrastructure\Scheduling\CrunzSchedulerAdapter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class SchedulingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Mutex binding - demo in-memory implementation.
        $this->app->singleton(MutexInterface::class, function ($app) {
            return new InMemoryMutex();
        });

        // Scheduler binding - Laravel by default.
        $this->app->singleton(SchedulerInterface::class, function ($app) {
            /** @var Schedule $schedule */
            $schedule = $app->make(Schedule::class);
            /** @var MutexInterface $mutex */
            $mutex = $app->make(MutexInterface::class);

            return new LaravelSchedulerAdapter($schedule, $mutex);

            // To switch to Crunz in the future, change to:
            // return new CrunzSchedulerAdapter($mutex);
        });
    }
}
