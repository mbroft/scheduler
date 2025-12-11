<?php
declare(strict_types=1);

namespace App\Infrastructure\Mutex;

use App\Domain\Scheduling\MutexInterface;

/**
 * Simple in-memory Mutex implementation.
 * This is mainly for demonstration and testing purposes.
 */
final class InMemoryMutex implements MutexInterface
{
    /** @var array<string,int> key => expiresTimestamp */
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
