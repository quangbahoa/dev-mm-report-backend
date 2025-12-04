<?php
declare(strict_types=1);

namespace app\internal\lock\Redis;

use app\internal\lock\Exceptions\LockException;

final class Locker implements \app\internal\lock\Locker
{
    private \Redis $redis;

    public function __construct(\Redis $redis)
    {
        $this->redis = $redis;
    }

    /**
     * 获取锁（非阻塞）
     *
     * @param string $key
     * @param $value
     * @param int $lockSeconds
     * @return void
     */
    public function lock(string $key, int $lockSeconds = self::DEFAULT_LOCK_SECONDS): void
    {
        $lockKey = "lock:{$key}";

        $lock = $this->redis->set($lockKey, 'lock', ['nx', 'ex' => $lockSeconds]);
        if (!$lock) {
            throw new LockException($lockKey);
        }
    }
}