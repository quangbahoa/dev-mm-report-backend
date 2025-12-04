<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\GoodsSpecAttr;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\Exception;
use think\exception\DbException;

/**
 * 购物车模型
 */
final class Cart extends \app\internal\model\Cart
{
    // 默认购物车商品最大条数
    const CART_DEFAULT_GOODS_MAX_NUM = 200;
    // 单个商品最大数量
    const SINGLE_GOODS_MAX_QUANTITY = 999;

    /**
     * 检查购物车商品数量是否超过最大值
     *
     * @param int $userID
     * @param int|null $maxNum
     * @return bool
     * @throws \InvalidArgumentException
     * @throws Exception
     */
    public static function checkCartGoodsCountExceeded(int $userID, ?int $maxNum = null): bool
    {
        if ($maxNum !== null && $maxNum <= 1) {
            throw new \InvalidArgumentException('maximum number of cart items cannot be less than 1');
        }

        $maxNum = $maxNum ?? self::CART_DEFAULT_GOODS_MAX_NUM;

        return (new self)->where('user_id', $userID)->count() >= $maxNum;
    }

    /**
     * 获取 用户 单个购物车商品
     *
     * @param int $userID
     * @param int $id
     * @return Cart|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchUserByID(int $userID, int $id): ?self
    {
        return (new self)->where('user_id', $userID)->where('id', $id)->find();
    }

    /**
     * 获取 用户 购物车 IDs 商品列表
     *
     * @param int $userID
     * @param int ...$ids
     * @return array|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchUserListByIDs(int $userID, int ...$ids): ?array
    {
        return (new self)->where('user_id', $userID)->whereIn('id', array_unique($ids))->select();
    }

    /**
     * 获取 用户 购物车商品列表
     *
     * @param int $userID
     * @param string $sortByAddTime
     * @return array
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function fetchListByUser(int $userID, string $sortByAddTime = 'desc'): array
    {
        if (!in_array($sortByAddTime, ['asc', 'desc'])) {
            throw new \InvalidArgumentException('invalid sortByAddTime');
        }

        return (new self)->where('user_id', $userID)
            ->order('add_time', $sortByAddTime)
            ->select();
    }

    /**
     * 获取 用户 购物车相同商品列表
     *
     * @param int $userID
     * @param int $shopID
     * @param int $goodsID
     * @param GoodsSpecAttr|null $goodsSpecAttr
     * @param bool $lock 是否加锁 如果 true 需要在事物中使用
     * @return self[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchUserListByShopGoodsSpecAttr(int $userID, int $shopID, int $goodsID, ?GoodsSpecAttr $goodsSpecAttr, bool $lock = false): array
    {
        $query = (new self)->where('user_id', $userID)
            ->where('shop_id', $shopID)
            ->where('goods_id', $goodsID)
            ->byGoodsSpecAttr($goodsSpecAttr);

        if ($lock) {
            $query->lock(true);
        }
        $query->order('id', 'asc');

        return $query->select();
    }

    /**
     * 设置 商品规格属性
     *
     * @param GoodsSpecAttr|null $goodsSpecAttr null 表示无规格属性
     * @return void
     */
    public function setGoodsSpecAttr(?GoodsSpecAttr $goodsSpecAttr = null): void
    {
        $this->setAttr('goods_attr', $goodsSpecAttr ? $goodsSpecAttr->toString(self::GOODS_ATTR_SEPARATOR) : '');
    }

    /**
     * 获取 数量
     *
     * @return int
     */
    public function getQuantity(): int
    {
        return (int)$this->getAttr('num');
    }

    /**
     * 设置 数量
     *
     * @param int $quantity
     * @return void
     */
    public function setQuantity(int $quantity): void
    {
        // 产品 @老俞 设定 不能超过 999，不用提示处理
        $value = min($quantity, self::SINGLE_GOODS_MAX_QUANTITY);

        $this->setAttr('num', $quantity);
    }

    /**
     * 添加 数量
     *
     * @param int $quantity
     * @return void
     */
    public function incrQuantity(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Quantity must be greater than 0');
        }

        $this->setAttr('num', $this->getAttr('num') + $quantity);
    }
}
