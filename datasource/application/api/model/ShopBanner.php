<?php
declare(strict_types=1);

namespace app\api\model;


use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\exception\DbException;

final class ShopBanner extends \app\internal\model\ShopBanner
{
    /**
     * 全局查询范围
     * @param Query $query
     * @return void
     */
    public static function base(Query $query)
    {
        $query->where('is_on', self::IS_ON_TRUE)
            ->where('status', self::STATUS_PASSED);
    }

    /**
     * 根据店铺ID获取轮播图列表
     * @param int $shopId
     * @param int $type
     * @return array
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchListByShopId(int $shopId, int $type = self::TYPE_WEB): array
    {
        return (new self)->where('shop_id', $shopId)
            ->where('type', $type)
            ->order('sort', 'desc')
            ->select();
    }
}