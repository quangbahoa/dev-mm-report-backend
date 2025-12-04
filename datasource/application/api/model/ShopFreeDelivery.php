<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\traits\fetcher\IDFetcher;

class ShopFreeDelivery extends \app\internal\model\ShopFreeDelivery
{
    use IDFetcher;

    /**
     * 根据店铺ID获取免运费设置
     *
     * @param int $shopID
     * @return self|null
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function fetchByShopID(int $shopID): ?self
    {
        return (new ShopFreeDelivery)->where('shop_id', $shopID)->find();
    }
}