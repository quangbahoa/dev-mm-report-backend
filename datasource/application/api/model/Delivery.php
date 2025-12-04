<?php
declare(strict_types=1);

namespace app\api\model;

/**
 * 运费配置
 */
final class Delivery extends \app\internal\model\Delivery
{
    /**
     * 根据店铺、国家、省份、分类IDs 获取运费配置
     * @param int $shopID
     * @param int $countryID
     * @param int|null $provinceID
     * @param int $categoryID
     * @return static
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function getByShopCountryProvinceCategory(int $shopID, int $countryID, ?int $provinceID, int $categoryID): ?self
    {
        return self::where('shop_id', $shopID)
            ->where('cid', $countryID)
            ->where('pid', $provinceID ?: 0)
            ->where('cate', $categoryID)
            ->find();
    }
}
