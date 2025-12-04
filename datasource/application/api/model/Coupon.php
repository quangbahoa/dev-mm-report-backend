<?php

namespace app\api\model;

use app\internal\model\traits\fetcher\IDFetcher;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\exception\DbException;

/**
 * 优惠券
 *
 * @method Query|static whereByShopOpened 店铺是否开启 查询范围
 * @use static::scopeWhereByShopOpened()
 */
final class Coupon extends \app\internal\model\Coupon
{
    /** @use IDFetcher */
    use IDFetcher;

    /**
     * 店铺开启 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByShopOpened(Query $query): void
    {
        $alias = \app\internal\model\Coupon::modelName();

        // 店铺是否开启
        $query->alias($alias)->where(function (Query $query) use ($alias) {
            $query->whereExists(
                (new Shops())->fetchSql()->whereByOpened()->whereExp('id', " = `{$alias}`.`shop_id`")->column('1')
            );
        });
    }

    /**
     * 获取 店铺 有效优惠券
     *
     * @param int $shopID
     * @return self[]
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function fetchValidListByShop(int $shopID): array
    {
        return (array)(new self)
            ->whereByValid()
            ->order('sort', 'asc')
            ->order('id', 'asc')
            ->where('shop_id', $shopID)
            ->select();
    }

    /**
     * 获取 多个店铺 有效优惠券
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws DataNotFoundException
     */
    public static function fetchValidListByShops(int ...$shopID): array
    {
        return (array)(new self)
            ->whereByValid()
            ->order('sort', 'asc')
            ->order('id', 'asc')
            ->where('shop_id', 'in', $shopID)
            ->select();
    }
}
