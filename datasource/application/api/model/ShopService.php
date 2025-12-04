<?php
declare(strict_types=1);

namespace app\api\model;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\exception\DbException;

final class ShopService extends \app\internal\model\ShopService
{
    /**
     * 定义全局查询范围
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query)
    {
        $query->where('status', self::STATUS_SHOW);
    }

    /**
     * 根据店铺ID获取店铺服务
     *
     * @param int $shopId
     * @return self[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchByShopId(int $shopId): array
    {
        return (new ShopService)->where('shop_id', $shopId)->select();
    }
}