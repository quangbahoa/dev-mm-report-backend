<?php
declare(strict_types=1);

namespace app\api\model;


use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;

class ThApply extends \app\internal\model\ThApply
{
    /**
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     */
    public static function fetchByOrderId(int $orderId): ?self
    {
        return (new ThApply)->where('order_id', $orderId)->find();
    }
}