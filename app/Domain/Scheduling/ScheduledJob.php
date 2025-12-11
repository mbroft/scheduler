<?php
declare(strict_types=1);

namespace App\Domain\Scheduling;

final class ScheduledJob
{
    public function __construct(
        public readonly string $name,
        public readonly string $cronExpression,     // e.g. "*/5 * * * *"
        public readonly JobInterface $job,
        public readonly ?string $description = null,
        public readonly ?string $mutexKey = null,
        public readonly int $mutexTtlSeconds = 300,
    ) {}
}
