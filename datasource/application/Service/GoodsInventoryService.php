<?php
declare(strict_types=1);

namespace app\Service;

use app\internal\model\Exceptions\InsufficientStockException;
use app\internal\model\Goods;
use app\internal\model\GoodsOption;
use app\internal\model\GoodsShop;
use app\internal\model\GoodsSpecAttr;
use app\internal\model\ShopStock;
use think\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;

/**
 * 商品库存服务
 */
class GoodsInventoryService
{
    public function __construct() {}

    /**
     * 获取实例
     * @return self
     */
    public static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }
        return $instance;
    }

    /**
     * 减少库存
     *
     * @param int $goodsShopID
     * @param GoodsSpecAttr|null $goodsSpecAttr
     * @param int $quantity
     * @return void
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws InsufficientStockException
     */
    public static function decrInventory(int $goodsShopID, ?GoodsSpecAttr $goodsSpecAttr, int $quantity): void
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('quantity cannot be less than 0');
        }

        // 获取商品信息
        $goodsShop = self::instance()->getGoodsShop($goodsShopID);

        Db::startTrans();
        try {
            if ($goodsSpecAttr === null) { // 无规格商品
                // 锁定囤货库存
                $lockedQuantity = self::instance()->lockShopStock($goodsShop->shop_id, $goodsShop->goods_id, ShopStock::NO_OPTION_GOODS_OPTION_ID, $quantity);

                $remainQuantity = $quantity - $lockedQuantity;
                if ($remainQuantity > 0) {
                    // 减少商品库存
                    self::instance()->decrGoodsStock($goodsShop->goods_id, $remainQuantity);
                }
            } else { // 多规格商品
                // 获取商品规格信息
                $goodsOption = self::instance()->getGoodsOption($goodsShop->goods_id, $goodsSpecAttr);

                // 锁定商品规格囤货库存
                $lockedQuantity = self::instance()->lockShopStock($goodsShop->shop_id, $goodsShop->goods_id, $goodsOption->id, $quantity);

                $remainQuantity = $quantity - $lockedQuantity;
                if ($remainQuantity > 0) {
                    // 减少商品规格库存
                    self::instance()->decrGoodsOptionStock($goodsOption->id, $remainQuantity);
                }
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 退回库存
     * @param int $goodsShopID
     * @param GoodsSpecAttr|null $goodsSpecAttr
     * @param int $quantity
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function returnInventory(int $goodsShopID, ?GoodsSpecAttr $goodsSpecAttr, int $quantity): void
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('quantity cannot be less than 0');
        }

        // 获取商品信息
        $goodsShop = self::instance()->getGoodsShop($goodsShopID);

        Db::startTrans();
        try {
            if ($goodsSpecAttr === null) { // 无规格商品
                // 释放囤货库存
                $releasedQuantity = self::instance()->releaseShopStock($goodsShop->shop_id, $goodsShop->goods_id, ShopStock::NO_OPTION_GOODS_OPTION_ID, $quantity);

                $remainQuantity = $quantity - $releasedQuantity;
                if ($remainQuantity > 0) {
                    // 增加商品库存
                    self::instance()->incrGoodsStock($goodsShop->goods_id, $remainQuantity);
                }
            } else { // 多规格商品
                // 获取商品规格信息
                $goodsOption = self::instance()->getGoodsOption($goodsShop->goods_id, $goodsSpecAttr);

                // 释放商品规格囤货库存
                $releasedQuantity = self::instance()->releaseShopStock($goodsShop->shop_id, $goodsShop->goods_id, $goodsOption->id, $quantity);

                $remainQuantity = $quantity - $releasedQuantity;
                if ($remainQuantity > 0) {
                    // 增加商品规格库存
                    self::instance()->incrGoodsOptionStock($goodsOption->id, $remainQuantity);
                }
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 获取 店铺商品
     * @param int $goodsShopID
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private function getGoodsShop(int $goodsShopID): GoodsShop
    {
        // 获取商品信息
        /** @var GoodsShop|null $goodsShop */
        $goodsShop = GoodsShop::newModelQuery()
            ->where('id', $goodsShopID)
            ->find();
        if (!$goodsShop) {
            throw new \InvalidArgumentException('goods shop not exists');
        }

        return $goodsShop;
    }

    /**
     * 获取 商品项
     *
     * @param int $goodsID
     * @param GoodsSpecAttr $goodsSpecAttr
     * @return GoodsOption
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private function getGoodsOption(int $goodsID, GoodsSpecAttr $goodsSpecAttr): GoodsOption
    {
        // 获取 商品项
        /** @var GoodsOption|null $goodsOption */
        $goodsOption = GoodsOption::newModelQuery()
            ->where('goods_id', $goodsID)
            ->whereBySpecAttr($goodsSpecAttr)
            ->find();
        if (!$goodsOption) {
            throw new \InvalidArgumentException('goods option notexists');
        }

        return $goodsOption;
    }

    /**
     * 减少 商品库存
     *
     * @param int $goodsID
     * @param GoodsSpecAttr|null $goodsSpecAttr
     * @param int $quantity
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws InsufficientStockException
     */
    private function decrGoodsStock(int $goodsID, int $quantity): void
    {
        Db::startTrans();
        try {
            /** @var Goods|null $goods */
            $goods = Goods::newModelQuery()
                ->where('id', $goodsID)
                ->lock(true)
                ->find();
            if (!$goods) {
                throw new \Exception('goods not exists');
            }

            $goods->decrStock($quantity);
            $goods->save();

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 增加 商品库存
     *
     * @param int $goodsID
     * @param int $quantity
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private function incrGoodsStock(int $goodsID, int $quantity): void
    {
        Db::startTrans();
        try {
            /** @var Goods|null $goods */
            $goods = Goods::newModelQuery()
                ->where('id', $goodsID)
                ->lock(true)
                ->find();
            if (!$goods) {
                throw new \Exception('goods not exists');
            }

            $goods->incrStock($quantity);
            $goods->save();

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 减少 商品规格库存
     * @param int $goodsOptionID
     * @param int $quantity
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws InsufficientStockException
     * @throws ModelNotFoundException
     */
    private function decrGoodsOptionStock(int $goodsOptionID, int $quantity): void
    {
        Db::startTrans();
        try {
            /** @var GoodsOption|null $goodsOption */
            $goodsOption = GoodsOption::newModelQuery()
                ->where('id', $goodsOptionID)
                ->lock(true)
                ->find();
            if (!$goodsOption) {
                throw new \Exception('goods option not exists');
            }
            $goodsOption->decrStock($quantity);
            $goodsOption->save();

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 增加 商品规格库存
     *
     * @param int $goodsOptionID
     * @param int $quantity
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private function incrGoodsOptionStock(int $goodsOptionID, int $quantity): void
    {
        Db::startTrans();
        try {
            /** @var GoodsOption|null $goodsOption */
            $goodsOption = GoodsOption::newModelQuery()
                ->where('id', $goodsOptionID)
                ->lock(true)
                ->find();
            if (!$goodsOption) {
                throw new \Exception('goods option not exists');
            }

            $goodsOption->incrStock($quantity);
            $goodsOption->save();
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 锁定 店铺囤货 库存
     *
     * @param int $shopID
     * @param int $goodsID
     * @param int $goodsOptionID
     * @param int $quantity
     * @return int 锁定库存数量
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private function lockShopStock(int $shopID, int $goodsID, int $goodsOptionID, int $quantity): int
    {
        Db::startTrans();
        try {
            // 获取 囤货 库存
            /** @var ShopStock[] $shopStocks */
            $shopStocks = ShopStock::newModelQuery()
                ->where('shop_id', $shopID)
                ->where('goods_id', $goodsID)
                ->where('option_id', $goodsOptionID)
                ->whereByHasStock()
                ->order('id', 'asc')
                ->lock(true)
                ->select();

            $lockedQuantity = 0;
            foreach ($shopStocks as $shopStock) {
                $lockedQuantity += $shopStock->lockStock($quantity);
                $shopStock->save();
                if ($lockedQuantity === $quantity) {
                    break;
                }
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }

        return $lockedQuantity;
    }

    /**
     * 释放 店铺囤货 库存
     *
     * @param int $shopID
     * @param int $goodsID
     * @param int $goodsOptionID
     * @param int $quantity
     * @return int
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private function releaseShopStock(int $shopID, int $goodsID, int $goodsOptionID, int $quantity): int
    {
        Db::startTrans();
        try {
            // 获取 囤货 库存
            /** @var ShopStock[] $shopStocks */
            $shopStocks = ShopStock::newModelQuery()
                ->where('shop_id', $shopID)
                ->where('goods_id', $goodsID)
                ->where('option_id', $goodsOptionID)
                ->whereByHasLocked()
                ->order('id', 'asc')
                ->lock(true)
                ->select();

            $releaseQuantity = 0;
            foreach ($shopStocks as $shopStock) {
                $releaseQuantity += $shopStock->releaseStock($quantity);
                $shopStock->save();
                if ($releaseQuantity === $quantity) {
                    break;
                }
            }

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }

        return $releaseQuantity;
    }
}
