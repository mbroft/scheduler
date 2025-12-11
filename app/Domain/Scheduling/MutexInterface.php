<?php
declare(strict_types=1);

namespace App\Domain\Scheduling;

interface MutexInterface
{
    /**
     * Try to acquire a lock for given key for given TTL.
     *
     * @return bool true if lock acquired, false if already locked
     */
    public function acquire(string $key, int $ttlSeconds): bool;

    /**
     * Release lock for given key.
     */
    public function release(string $key): void;

    /**
     * Check if lock currently exists (and is not expired).
     */
    public function exists(string $key): bool;
}
