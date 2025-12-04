<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\GoodsSpecAttr;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;

/**
 * 立即购买商品
 */
class Purch extends \app\internal\model\Purch
{
    const MAX_QUANTITY = 999;

    /**
     * 检查数量是否超过最大值
     *
     * @param int $value
     * @return bool
     */
    public static function isQuantityExceeded(int $value): bool
    {
        return $value > self::MAX_QUANTITY;
    }

    /**
     * 根据用户ID获取立即购买商品
     * 需要在事物中使用
     *
     * @param int $userID
     * @return self|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchLockByUser(int $userID): ?self
    {
        return (new self)->where('user_id', $userID)
            ->lock(true)
            ->find();
    }

    /**
     * 根据用户ID和ID获取立即购买商品
     *
     * @param int $userID
     * @param int $id
     * @return self|null
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function fetchUserByID(int $userID, int $id): ?self
    {
        return self::where('user_id', $userID)
            ->where('id', $id)
            ->find();
    }

    /**
     * 获取 商品规格属性
     *
     * @return GoodsSpecAttr|null
     */
    public function getGoodsSpecAttr(): ?GoodsSpecAttr
    {
        return GoodsSpecAttr::fromSpecItemIDsStr($this->getGoodsAttr());
    }

    /**
     * 设置 商品属性
     *
     * @param GoodsSpecAttr|null $goodsSpecAttr null 表示无规格属性
     * @return void
     */
    public function setGoodsSpecAttr(?GoodsSpecAttr $goodsSpecAttr): void
    {
        $this->setAttr('goods_attr', $goodsSpecAttr ? $goodsSpecAttr->toString(self::GOODS_ATTR_SEPARATOR) : '');
    }

    /**
     * 设置 数量
     *
     * @param int $quantity
     * @return void
     */
    public function setQuantity(int $quantity): void
    {
        if (self::isQuantityExceeded(($quantity))) {
            throw new \InvalidArgumentException('number must be less than ' . self::MAX_QUANTITY);
        }

        $this->setAttr('num', $quantity);
    }

    /**
     * 设置 秒杀商品
     *
     * @param int $placeGoodsID
     * @return void
     */
    public function setPlaceGoods(int $placeGoodsID): void
    {
        $this->setAttr('place_goods_id', $placeGoodsID);
        $this->setAttr('goods_type', self::GOODS_TYPE_PLACE);
    }

    /**
     * 设置邀请码
     *
     * @param string $inviteCode
     * @return void
     */
    public function setInviteCode(string $inviteCode): void
    {
        $this->setAttr('invite_code', $inviteCode);
    }

    /**
     * 将 商品属性字符串 转换成 ID数组
     *
     * @param string $goodsAttr
     * @return int[]
     */
    private static function goodsAttrToIDs(string $goodsAttr): array
    {
        $goodsAttr = self::goodsAttrFormat($goodsAttr);
        if ($goodsAttr === '') {
            return [];
        }

        return array_map('intval', explode(self::GOODS_ATTR_SEPARATOR, $goodsAttr));
    }

    /**
     * 将 ID数组 转换成 商品属性字符串
     *
     * @param int[] $goodsAttrIDs
     * @return string
     */
    private static function goodsAttrFromIDs(array $goodsAttrIDs): string
    {
        $goodsAttr = implode(self::GOODS_ATTR_SEPARATOR, $goodsAttrIDs);

        return self::goodsAttrFormat($goodsAttr);
    }
}
