<?php

namespace app\Service;

class LockService
{
    public static function getRedis()
    {
        // 连接到 Redis
        $redis = new \Redis();

        $redis->connect(
            config('redis.host') ?: '127.0.0.1',
            (int)config('redis.port') ?: 6379,
        );
        return $redis;
    }

    /**
     * 获取锁（非阻塞）
     * @param string $key 缓存KEY
     * @param string $value 锁的值，确保唯一性
     * @param int $lockSecond 锁定时间（秒）
     * @return bool 成功:true，失败:false
     */
    public static function lock($key, $value, $lockSecond = 5)
    {
        $strKey = 'lock:' . $key;
        $redis = self::getRedis();

        // 直接尝试获取锁，如果锁已存在，返回 false
        $lock = $redis->set($strKey, $value, ['nx', 'ex' => $lockSecond]);
        return (bool) $lock;
    }

    public function release($key, $value)
    {
        $redis = self::getRedis();
        $strKey = 'lock:' . $key;
        $lua = <<<'LUA'
        if redis.call('get', KEYS[1]) == ARGV[1] then
            return redis.call('del', KEYS[1])
        else
            return 0
        end
LUA;

        return (bool) $redis->eval($lua, [$strKey, $value], 1);
    }

    /**
     * 获取当前微秒。
     *
     * @return bigint
     */
    protected static function getMicroTime()
    {
        return bcmul(microtime(true), 1000000);
    }

    public static function checkLock($key, $lockSecond = 5)
    {
        $lock     = self::lock($key, 'lock', $lockSecond);
        if (!$lock) {
            api_throw('Operation is too frequent, please try again later');
        }
    }
}
