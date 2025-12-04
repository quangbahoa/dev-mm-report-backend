<?php
/**
 * 计算运费
 *
 * @param int $shopID 商家ID
 * @param int $countryID 国家ID
 * @param int $provinceID 省份ID
 * @param int $categoryID 分类ID
 * @param float $unitWeight 单位重量
 * @param int $quantity 数量
 * @return float
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\ModelNotFoundException
 * @throws \think\exception\DbException
 */
function computeShippingFee(int $countryID, int $provinceID, int $categoryID, float $unitWeight, int $quantity = 1): float
{
    $shopID = 0;
    // $totalWeight = (float)bcmul($unitWeight, $quantity, 2);
    // 总重量 为 0， 返回 0。
    // if ($totalWeight <= 0) {
    //     return 0;
    // }
    // 总重量 为 0， 返回 首重价格。

    /** @var array<string, app\api\model\Delivery|null> $deliveryIndices */
    static $deliveryIndices = [];

    $deliveryProvider = function (int $shopID, int $countryID, int $provinceID, int $categoryID) use (&$deliveryProvider, &$deliveryIndices): ?app\api\model\Delivery {
        $indexKey = implode(';', [$shopID, $countryID, $provinceID, $categoryID]);

        // 如果缓存中已存在结果，直接返回
        if (array_key_exists($indexKey, $deliveryIndices)) {
            return $deliveryIndices[$indexKey];
        }

        // 获取分类信息
        $category = app\api\model\Category::fetchByID($categoryID);
        if (!$category) {
            return null;
        }

        // 获取当前分类的省份运费配置
        $delivery = app\api\model\Delivery::getByShopCountryProvinceCategory($shopID, $countryID, $provinceID, $category->id);

        if ($delivery) {
            $deliveryIndices[$indexKey] = $delivery;
            return $delivery;
        }

        // 获取上级分类的省份运费配置。
        $delivery = app\api\model\Delivery::getByShopCountryProvinceCategory($shopID, $countryID, $provinceID, $category->pid);
        if ($delivery) {
            $deliveryIndices[$indexKey] = $delivery;
            return $delivery;
        }

        // 获取当前分类的国家运费配置
        $delivery = app\api\model\Delivery::getByShopCountryProvinceCategory(
            $shopID, $countryID, null, $category->id
        );
        if ($delivery) {
            $deliveryIndices[$indexKey] = $delivery;
            return $delivery;
        }

        // 获取上级分类的省份运费配置。
        $delivery = app\api\model\Delivery::getByShopCountryProvinceCategory(
            $shopID, $countryID, null, $category->pid
        );
        if ($delivery) {
            $deliveryIndices[$indexKey] = $delivery;
            return $delivery;
        }

        // 获取上级分类的运费配置。
        $delivery                   = $deliveryProvider($shopID, $countryID, $provinceID, $category->pid);
        $deliveryIndices[$indexKey] = $delivery;
        return $delivery;
    };

    // 调用递归函数获取运费配置
    $delivery = $deliveryProvider($shopID, $countryID, $provinceID, $categoryID);

    // 单价 * 数量
    return $delivery ? (float)bcmul((string)$delivery->calculateCost($unitWeight), (string)$quantity) : 0;
}

	/**
	 * 添加后台日志
	 * @param $log 操作类型
	 * @param $tables 操作数据表
	 * @param $opid 操作主键ID
	 */
	function ys_admin_logs($log,$tables,$opid)
	{
		return \app\admin\controller\AdminLog::add($log,$tables,$opid);
	}