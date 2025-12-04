<?php
declare(strict_types=1);

namespace app\internal;

use app\internal\lock\Redis\Locker;

/**
 * @return Locker
 * @throws \RedisException
 */
function locker(): Locker
{
    static $locker = null;
    if ($locker === null) {
        $redis  = new \Redis([
            'host' => config('redis.host'),
            'port' => (int)config('redis.port'),
        ]);
        $locker = new Locker($redis);
    }

    return $locker;
}

/**
 * 获取锁（非阻塞）
 * @param string $key
 * @param int $lockSecond
 * @return void
 * @throws \Exception
 */
function lock(string $key, int $lockSecond = 5)
{
    $res = \app\internal\locker()->lock($key, $lockSecond);
    if ($res === false) {
        throw new \Exception('lock exists');
    }
}