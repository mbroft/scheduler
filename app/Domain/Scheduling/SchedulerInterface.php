<?php
declare(strict_types=1);

namespace App\Domain\Scheduling;

interface SchedulerInterface
{
    public function register(ScheduledJob $job): void;
}
