<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\NewModelQuery;
use think\Model;

/**
 * 立即购买商品 基础模型
 *
 * @property int $id ID
 * @property int $user_id 买家id
 * @property int $goods_shop_id 关联 商品ID
 * @property int $shop_id 店铺id
 * @property int $goods_id 商品ID
 * @property int $goods_type 1正常商品 2秒杀商品
 */
class Purch extends Model
{
    use NewModelQuery;

    // 商品属性分隔符
    const GOODS_ATTR_SEPARATOR = '_';

    const GOODS_TYPE_NORMAL = 1; // 普通商品
    const GOODS_TYPE_PLACE  = 2; // 秒杀商品

    // 只读字段
    protected $readonly = ['id'];

    // 保存自动完成列表
    protected $auto = ['num', 'goods_attr'];

    // 字段类型或者格式转换
    protected $type = [
        'id'             => 'integer', // ID
        'user_id'        => 'integer', // 买家id
        'goods_shop_id'  => 'integer', // 关联 商品ID
        'shop_id'        => 'integer', // 店铺id
        'goods_id'       => 'integer', // 商品ID
        'goods_attr'     => 'string',  // 商品属性
        'goods_type'     => 'integer', // 商品类型 1普通商品 2秒杀商品
        'num'            => 'integer', // 数量
        'place_goods_id' => 'integer', // 秒杀商品关联ID
        'invite_code'    => 'string',  // 邀请码
    ];

    /**
     * 商品属性 获取器
     *
     * @param string $value
     * @return string
     */
    protected function getGoodsAttrAttr(string $value): string
    {
        $goodsSpecAttr = GoodsSpecAttr::fromSpecItemIDsStr($value);

        return $goodsSpecAttr ? $goodsSpecAttr->toString(self::GOODS_ATTR_SEPARATOR) : '';
    }

    /**
     * 商品属性 修改器
     *
     * @param mixed $value
     * @return string
     */
    protected function setGoodsAttrAttr($value): string
    {
        $goodsSpecAttr = GoodsSpecAttr::fromSpecItemIDsStr((string)$value);

        return $goodsSpecAttr ? $goodsSpecAttr->toString(self::GOODS_ATTR_SEPARATOR) : '';

    }

    /**
     * 数量 修改器
     *
     * @param $value
     * @return int
     */
    protected function setNumAttr($value): int
    {
        $value = (int)$value;
        if ($value <= 0) {
            throw new \InvalidArgumentException('number must be greater than 0');
        }

        return $value;
    }

    /**
     * 判断 是否为普通商品
     *
     * @return bool
     */
    public function isNormalGoods(): bool
    {
        return $this->getGoodsType() === self::GOODS_TYPE_NORMAL;
    }

    /**
     * 判断 是否为秒杀商品
     *
     * @return bool
     */
    public function isPlaceGoods(): bool
    {
        return $this->getGoodsType() === self::GOODS_TYPE_PLACE;
    }

    /**
     * 获取 商品类型
     *
     * @return int
     */
    public function getGoodsType(): int
    {
        return (int)$this->getAttr('goods_type');
    }

    /**
     * 获取 商品属性
     *
     * @return string
     */
    public function getGoodsAttr(): string
    {
        return (string)$this->getAttr('goods_attr');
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
     * 判断 是否有 秒杀商品ID
     *
     * @return bool
     */
    public function hasPlaceGoodsID(): bool
    {
        return $this->getPlaceGoodsID() > 0;
    }

    /**
     * 获取 秒杀商品ID
     *
     * @return int
     */
    public function getPlaceGoodsID(): int
    {
        return (int)$this->getAttr('place_goods_id');
    }

    /**
     * 获取 邀请码
     *
     * @return string
     */
    public function getInviteCode(): string
    {
        return (string)$this->getAttr('invite_code');
    }
}