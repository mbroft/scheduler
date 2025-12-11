<?php
declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Scheduling\JobInterface;

final class CleanupTempFilesJob implements JobInterface
{
    public function getName(): string
    {
        return 'cleanup-temp-files';
    }

    public function execute(): void
    {
        // TODO: Inject and use a filesystem service in real implementation.
        // For demo purposes, we just append a line to a log file.
        if (!\function_exists('storage_path')) {
            return;
        }

        $logDir = \storage_path('logs');
        if (!\is_dir($logDir)) {
            @\mkdir($logDir, 0777, true);
        }

        $logFile = $logDir . DIRECTORY_SEPARATOR . 'cleanup-temp-files.log';
        @\file_put_contents($logFile, \date('c') . " - cleaned\n", FILE_APPEND);
    }
}
