# Scheduler & Mutex – návrh architektury (testovací zadání)

Cílem je mít plánovač úloh (scheduler), který není pevně svázaný s konkrétní implementací
(Laravel Scheduler, Crunz) ani s konkrétní implementací mutexu (locku).

Aplikace pracuje pouze s doménovými rozhraními, konkrétní technologie je schovaná v adaptérech.


## Struktura projektu

```text
app/
 ├─ Domain/
 │   └─ Scheduling/
 │       ├─ JobInterface.php
 │       ├─ ScheduledJob.php
 │       ├─ SchedulerInterface.php
 │       ├─ MutexInterface.php
 │       └─ ScheduleDefinition.php
 ├─ Infrastructure/
 │   ├─ Scheduling/
 │   │   ├─ LaravelSchedulerAdapter.php
 │   │   └─ CrunzSchedulerAdapter.php
 │   └─ Mutex/
 │       └─ InMemoryMutex.php
 ├─ Jobs/
 │   └─ CleanupTempFilesJob.php
 ├─ Providers/
 │   └─ SchedulingServiceProvider.php
 └─ Console/
     └─ Kernel.php
```


## Doménová vrstva

### JobInterface

Reprezentuje konkrétní úlohu (job), kterou lze naplánovat a spustit:

```php
interface JobInterface
{
    public function getName(): string;
    public function execute(): void;
}
```

### ScheduledJob

Value objekt, který popisuje naplánovaný job:

```php
final class ScheduledJob
{
    public function __construct(
        public readonly string $name,
        public readonly string $cronExpression,
        public readonly JobInterface $job,
        public readonly ?string $description = null,
        public readonly ?string $mutexKey = null,
        public readonly int $mutexTtlSeconds = 300,
    ) {}
}
```

### SchedulerInterface

Abstrakce nad schedulerem (Laravel / Crunz / cokoliv jiného):

```php
interface SchedulerInterface
{
    public function register(ScheduledJob $job): void;
}
```

Aplikace nikdy nevolá Laravel `Schedule` nebo Crunz API přímo, ale pracuje pouze s `SchedulerInterface`.


### MutexInterface

Abstrakce nad mechanismem lockování jobů:

```php
interface MutexInterface
{
    public function acquire(string $key, int $ttlSeconds): bool;
    public function release(string $key): void;
    public function exists(string $key): bool;
}
```

Díky tomu nejsme vázaní na Laravelí `withoutOverlapping()` ani na konkrétní storage – implementace
může být v paměti, v DB, v Redis, atd.


### ScheduleDefinition

Centrální místo, kde se definují naplánované joby – bez závislosti na frameworku:

```php
final class ScheduleDefinition
{
    public static function define(SchedulerInterface $scheduler): void
    {
        $scheduler->register(
            new ScheduledJob(
                name: 'cleanup-temp-files',
                cronExpression: '0 * * * *',
                job: new CleanupTempFilesJob(),
                description: 'Cleans up temporary files.',
                mutexKey: 'job:cleanup-temp-files',
                mutexTtlSeconds: 3600,
            )
        );

        // další joby...
    }
}
```


## Infrastructure – adaptéry

### LaravelSchedulerAdapter

Adapter, který implementuje `SchedulerInterface` a registruje joby do Laravel scheduleru
(`Illuminate\Console\Scheduling\Schedule`).

Klíčové vlastnosti:

- používá **vlastní** `MutexInterface` (ne Laravel `withoutOverlapping()`)
- cron zápis se předává přímo do Laravel eventu

Zjednodušeně:

```php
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
```


### CrunzSchedulerAdapter

Adapter nad [Crunz](https://github.com/crunzphp/crunz), který používá stejné doménové API.

Stručně:

```php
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

    public function getSchedule(): Schedule
    {
        return $this->schedule;
    }
}
```

Díky tomu lze přepnout z Laravelu na Crunz změnou DI konfigurace, bez zásahu do domény.


## Mutex – ukázková implementace

Pro účely demonstrace je použitý jednoduchý `InMemoryMutex`:

```php
final class InMemoryMutex implements MutexInterface
{
    /** @var array<string,int> */
    private array $locks = [];

    public function acquire(string $key, int $ttlSeconds): bool
    {
        $now = time();

        if (isset($this->locks[$key]) && $this->locks[$key] > $now) {
            return false;
        }

        $this->locks[$key] = $now + $ttlSeconds;

        return true;
    }

    public function release(string $key): void
    {
        unset($this->locks[$key]);
    }

    public function exists(string $key): bool
    {
        $now = time();

        if (!isset($this->locks[$key])) {
            return false;
        }

        if ($this->locks[$key] <= $now) {
            unset($this->locks[$key]);
            return false;
        }

        return true;
    }
}
```

V produkci by se místo toho zaregistrovala implementace nad Redis / DB, ale doména ani adaptéry
se měnit nemusí.


## Napojení do Laravelu

### Kernel

```php
final class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void
    {
        $scheduler = app(\App\Domain\Scheduling\SchedulerInterface::class);
        \App\Domain\Scheduling\ScheduleDefinition::define($scheduler);
    }
}
```


### Service Provider

```php
final class SchedulingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MutexInterface::class, function ($app) {
            return new InMemoryMutex(); // nebo Redis/DB implementace
        });

        $this->app->singleton(SchedulerInterface::class, function ($app) {
            $schedule = $app->make(Schedule::class);
            $mutex = $app->make(MutexInterface::class);

            return new LaravelSchedulerAdapter($schedule, $mutex);
        });
    }
}
```

Pro přechod na Crunz by stačilo změnit binding:

```php
$this->app->singleton(SchedulerInterface::class, function ($app) {
    $mutex = $app->make(MutexInterface::class);
    return new CrunzSchedulerAdapter($mutex);
});
```


## Shrnutí

- Doména závisí pouze na `SchedulerInterface`, `JobInterface`, `MutexInterface` a `ScheduledJob`.
- Konkrétní framework (Laravel / Crunz) je zapouzdřen v adaptérech ve složce `Infrastructure/Scheduling`.
- Implementace mutexu je v samostatné infrastrukturní vrstvě `Infrastructure/Mutex`.
- Přepnutí mezi Laravel Schedulerem a Crunz spočívá pouze ve změně DI bindingu, ne v přepisování business logiky.
