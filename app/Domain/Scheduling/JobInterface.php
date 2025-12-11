<?php
declare(strict_types=1);

namespace App\Domain\Scheduling;

interface JobInterface
{
    public function getName(): string;

    public function execute(): void;
}
