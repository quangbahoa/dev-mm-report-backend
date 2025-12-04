<?php
declare(strict_types=1);

namespace app\internal\lock;

use app\internal\lock\Exceptions\LockException;

interface Locker
{
    const DEFAULT_LOCK_SECONDS = 5;

    /**
     * @param string $key
     * @param int $lockSeconds
     * @throws LockException
     */
    public function lock(string $key, int $lockSeconds = self::DEFAULT_LOCK_SECONDS): void;
}
