<?php
declare(strict_types=1);

namespace app\Service\ShopDeliveryFee;

use app\Service\ShopDeliveryFee\DeliveryFee\FreeDelivery;
use app\Service\ShopDeliveryFee\DeliveryFee\IncrDeliveryFee;
use think\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Log;

final class DeliveryFeeCalculator
{
    private const FREE_DELIVERY_OPENED_TRUE = 1;

    public static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }

        return $instance;
    }

    /**
     * @param int $shopID
     * @param float $totalPrice
     * @param DeliveryFeeGoodsItem[] $goodsItems
     * @param DeliveryFeeDestination $destination
     * @return DeliveryFee
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public function calculate(int $shopID, float $totalPrice, array $goodsItems, DeliveryFeeDestination $destination): DeliveryFee
    {
        // 店铺免运费
        $shopFreeDelivery = self::getShopFreeDelivery($shopID);
        if ($shopFreeDelivery !== null && $shopFreeDelivery->isFree($totalPrice)) {
            Log::log("店铺 {$shopID} 免运费");
            return new DeliveryFee(
                $shopID,
                array_map(fn($item) => new DeliveryFeeItem($item->goodsID(), $item->goodsAttr(), 0), $goodsItems)
            );
        }

        $deliveryFeeItems = [];

        $_tmpGoodsItems = $goodsItems;
        // 商品免运费
        $goodsFreeDeliveries = self::getGoodsFreeDeliveries($shopID, array_map(fn($item) => $item->goodsID(), $_tmpGoodsItems));
        foreach ($goodsFreeDeliveries as $goodsID => $_goodsFreeDelivery) {
            // 判断是否免运费
            $_items = array_filter($_tmpGoodsItems, fn($goodsItem) => $goodsItem->goodsID() === $goodsID);
            // 合并单个商品下多个规格的总实付金额
            if ($_goodsFreeDelivery->isFree((float)array_reduce($_items, fn($carry, $item) => bcadd((string)$carry, (string)$item->totalPrice(), 2), '0'))) {
                Log::log("商品 {$goodsID} 免运费");
                $deliveryFeeItems = array_merge($deliveryFeeItems, array_map(fn($item) => new DeliveryFeeItem($item->goodsID(), $item->goodsAttr(), 0), $_items));
                // 移除已经添加到 $deliveryFeeItems 的商品
                $_tmpGoodsItems = array_filter($_tmpGoodsItems, fn($item) => $item->goodsID() !== $goodsID);
            }
            unset($_items);
        }

        // 采购订单运费
        foreach ($_tmpGoodsItems as $_key => $_item) {
            if ($_item->isPurchaseGoods()) {
                Log::log("商品 {$_item->goodsID()} 采购订单运费");
                $deliveryFeeItems[] = new DeliveryFeeItem($_item->goodsID(), $_item->goodsAttr(), $_item->purchaseFreight());
                // 移除已经添加到 $deliveryFeeItems 的商品
                unset($_tmpGoodsItems[$_key]);
            }

            unset($_key, $_item);
        }

        // 自营商品分类运费
        if (count($_tmpGoodsItems) > 0) {
            $regionDeliveryFees = self::getRegionDeliveryFees($shopID, $destination, array_map(fn($item) => $item->categoryID(), $_tmpGoodsItems));
            foreach ($regionDeliveryFees as $_categoryID => $_regionDeliveryFee) {
                $_items = array_filter($_tmpGoodsItems, fn($goodsItem) => $goodsItem->categoryID() === $_categoryID);
                foreach ($_items as $_item) {
                    Log::log("商品 {$_item->goodsID()} 自营商品分类运费");
                    // 获取费用
                    $deliveryFeeItems[] = new DeliveryFeeItem($_item->goodsID(), $_item->goodsAttr(), $_regionDeliveryFee->deliveryFee($_item->num()));
                    // 移除已经添加到 $deliveryFeeItems 的商品
                    unset($_tmpGoodsItems[array_search($_item, $_tmpGoodsItems, true)]);
                }
                unset($_items);
            }
        }

        // 默认免配送
        return new DeliveryFee(
            $shopID,
            array_merge(
                $deliveryFeeItems,
                array_map(fn($goodsItem) => new DeliveryFeeItem($goodsItem->goodsID(), $goodsItem->goodsAttr(), 0), $_tmpGoodsItems)
            )
        );
    }


    /**
     * 店铺免运费
     * @param int $shopID
     * @return FreeDelivery|null
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    private static function getShopFreeDelivery(int $shopID): ?FreeDelivery
    {
        $row = Db::name('shop_free_delivery')
            ->where('shop_id', $shopID)
            ->find();

        if ($row === null || (int)$row['opened'] !== self::FREE_DELIVERY_OPENED_TRUE) {
            return null;
        }

        return new FreeDelivery((float)$row['threshold_price']);
    }

    /**
     * 商品免运费
     * @param int $shopID
     * @param array $goodsIDs
     * @return array<int, FreeDelivery>
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    private static function getGoodsFreeDeliveries(int $shopID, array $goodsIDs): array
    {
        $goodsIDs = array_unique(array_map('intval', $goodsIDs));

        if (count($goodsIDs) === 0) {
            return [];
        }

        $rows = Db::name('goods_shop')
            ->where('shop_id', $shopID)
            ->where('goods_id', 'in', $goodsIDs)
            ->select();

        $map = [];
        foreach ($rows as $row) {
            if ((int)$row['free_delivery_opened'] !== self::FREE_DELIVERY_OPENED_TRUE) {
                continue;
            }
            $map[(int)$row['goods_id']] = new FreeDelivery((float)$row['free_delivery_threshold_price']);
        }

        return $map;
    }

    /**
     * 区域配送费用
     * @param int $shopID
     * @param DeliveryFeeDestination $destination
     * @param array $goodsCategoryIDs
     * @return array<int, IncrDeliveryFee>
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    private static function getRegionDeliveryFees(int $shopID, DeliveryFeeDestination $destination, array $goodsCategoryIDs): array
    {
        $goodsCategoryIDs = array_unique(array_map('intval', $goodsCategoryIDs));
        if (count($goodsCategoryIDs) === 0) {
            return [];
        }

        /** @var array $categories 品类信息 */
        $categories = Db::name('category')
            ->where('id', 'in', $goodsCategoryIDs)
            ->select();

        if (count($categories) === 0) {
            return [];
        }

        // 获取二级分类运费
        /** @var int[] $secondCategoryIDs 二级分类的 IDs */
        $secondCategoryIDs = array_unique(array_map('intval', array_column($categories, 'pid')));

        /** @var callable(int $secondCategoryID): ?IncrDeliveryFee $secondCategoryDeliveryFeeProvider 二级分类的运费 */
        $secondCategoryDeliveryFeeProvider = (function ($secondCategoryIDs) use ($shopID, $destination) {
            /** @var array $rows */
            $rows = Db::name('delivery')
                ->where('shop_id', $shopID)
                ->where('second_cate_id', '<>', 0)
                ->where('cid', $destination->countryID())
                ->where('pid', $destination->provinceID())
                ->where('second_cate_id', 'in', $secondCategoryIDs)
                ->select();

            $map = array_combine(
                array_column($rows, 'second_cate_id'),
                array_map(fn($row) => new IncrDeliveryFee((float)$row['price'], (float)$row['multiple']), $rows)
            );

            return fn(int $secondCategoryID) => $map[$secondCategoryID] ?? null;
        })($secondCategoryIDs);

        // 获取一级分类运费
        // 通过二级分类的 pid 获取一级分类
        /** @var callable(int $secondCategoryID): ?array $secondCategoryProvider 二级分类信息 */
        $secondCategoryProvider = (function ($secondCategoryIDs) {
            /** @var array $rows */
            $rows = Db::name('category')
                ->where('id', 'in', $secondCategoryIDs)
                ->select();

            $map = array_combine(
                array_column($rows, 'id'),
                $rows
            );

            return fn(int $secondCategoryID) => $map[$secondCategoryID] ?? null;
        })($secondCategoryIDs);

        /** @var callable(int $firstCategoryID): ?IncrDeliveryFee $firstCategoryDeliveryFeeProvider 一级分类运费 */
        $firstCategoryDeliveryFeeProvider = (function ($firstCategoryIDs) use ($shopID, $destination) {
            /** @var array $rows */
            $rows = Db::name('delivery')
                ->where('shop_id', $shopID)
                ->where('second_cate_id', 0)
                ->where('cid', $destination->countryID())
                ->where('pid', $destination->provinceID())
                ->where('cate_id', 'in', $firstCategoryIDs)
                ->select();

            $map = array_combine(
                array_column($rows, 'cate_id'),
                array_map(fn($row) => new IncrDeliveryFee((float)$row['price'], (float)$row['multiple']), $rows)
            );

            return fn(int $firstCategoryID) => $map[$firstCategoryID] ?? null;
        })(array_unique(array_map('intval', array_column(
            array_filter(array_map($secondCategoryProvider, $secondCategoryIDs)),
            'pid'
        ))));

        $map = [];

        foreach ($categories as $category) {
            $secondCategoryID = (int)$category['pid'];
            if ($secondCategoryID === 0) {
                continue;
            }

            // 关联二级分类的运费
            $secondCategoryDeliveryFee = $secondCategoryDeliveryFeeProvider($secondCategoryID);
            if ($secondCategoryDeliveryFee !== null) {
                $map[$category['id']] = $secondCategoryDeliveryFee;
            } else {
                // 关联一级分类的运费
                $secondCategory = $secondCategoryProvider($secondCategoryID);
                if ($secondCategory === null) {
                    continue;
                }
                $firstCategoryID = (int)$secondCategory['pid'];
                if ($firstCategoryID === 0) {
                    continue;
                }
                $firstCategoryDeliveryFee = $firstCategoryDeliveryFeeProvider($firstCategoryID);
                if ($firstCategoryDeliveryFee !== null) {
                    $map[$category['id']] = $firstCategoryDeliveryFee;
                }
            }
        }

        return $map;
    }

    // public function getDeliveryFee($cate_id,$shop_id,$country_id,$province_id,$num)
    // {
    //     // 二级分类 ID
    //     $pid = Db::name('category')->where('id',$cate_id)->value('pid');
    //     // 一级分类 ID
    //     $ppid = Db::name('category')->where('id',$pid)->value('pid');
    //     if(!$ppid){
    //         $ppid = $pid;
    //         $pid = $cate_id;
    //     }
    //     $where['shop_id'] = $shop_id;
    //     $where['cid'] = $country_id;
    //     $where['cate_id'] = $ppid;
    //     if(Db::name('delivery')->where($where)->where('pid',$province_id)->count()){
    //         $where['pid'] = $province_id;
    //     }
    //     if(Db::name('delivery')->where($where)->where('second_cate_id',$pid)->count()){
    //         $where['second_cate_id'] = $pid;
    //     }
    //     $data = Db::name('delivery')->where($where)->find();
    //     // 当省份和二级类没有在一个设置中配置时，以省份配置的运费优先
    //     if(!$data){
    //         unset($where['second_cate_id']);
    //         $data = Db::name('delivery')->where($where)->find();
    //     }
    //     return bcadd($data['price'],($num-1)*$data['multiple'],2);
    // }
    
}