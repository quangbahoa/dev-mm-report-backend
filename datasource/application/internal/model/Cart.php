<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\NewModelQuery;
use think\db\Query;
use think\Model;

/**
 * 购物车 基础类
 *
 * @property int $id
 * @property int $user_id 买家id
 * @property int $goods_shop_id 店铺的商品id
 * @property int $shop_id 店铺id
 * @property int $goods_id 商品id
 * @property string $goods_attr 商品属性
 * @property int $num 数量
 *
 * @method static Query|static byGoodsSpecAttr(?GoodsSpecAttr $goodsSpecAttr) 查询范围
 * @see static::scopeByGoodsSpecAttr()
 */
class Cart extends Model
{
    use NewModelQuery;

    // 商品属性分隔符
    const GOODS_ATTR_SEPARATOR = '_';

    // 商品属性标签分隔符
    const GOODS_ATTR_LABEL_SEPARATOR = ',';


    // 只读字段
    protected $readonly = [
        'id', 'user_id', 'shop_id', 'goods_shop_id', 'goods_id'
    ];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;
    // 创建时间字段
    protected $createTime = 'add_time';
    // 更新时间字段
    protected $updateTime = false;

    // 保存自动完成列表
    protected $auto = ['num', 'goods_attr'];

    // 字段类型或者格式转换
    protected $type = [
        'id'            => 'integer', // ID
        'user_id'       => 'integer', // 买家id
        'goods_shop_id' => 'integer', // 关联 商品ID
        'shop_id'       => 'integer', // 店铺id
        'goods_id'      => 'integer', // 商品ID
        'goods_attr'    => 'string',  // 商品属性
        'num'           => 'integer', // 数量
        'add_time'      => 'integer', // 添加时间
    ];

    /**
     * 商品属性 获取器
     *
     * @param string $value
     * @return string
     */
    protected function getGoodsAttrAttr(string $value): string
    {
        $goodsSpecAttr = GoodsSpecAttr::fromSpecItemIDsStr($value, self::GOODS_ATTR_SEPARATOR);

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
        $goodsSpecAttr = GoodsSpecAttr::fromSpecItemIDsStr((string)$value, self::GOODS_ATTR_SEPARATOR);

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
     * 获取 商品规格属性
     *
     * @return GoodsSpecAttr|null
     */
    public function getGoodsSpecAttr(): ?GoodsSpecAttr
    {
        return GoodsSpecAttr::fromSpecItemIDsStr($this->getAttr('goods_attr'), self::GOODS_ATTR_SEPARATOR);
    }

    /**
     * 获取 商品规格属性 字符串
     *
     * @return string
     */
    public function getGoodsAttr(): string
    {
        $goodsSpecAttr = $this->getGoodsSpecAttr();
        return $goodsSpecAttr ? $goodsSpecAttr->toString(self::GOODS_ATTR_SEPARATOR) : '';
    }

    /**
     * 添加时间 排序 查询范围
     *
     * @param Query $query
     * @param bool $desc
     * @return void
     */
    public function scopeSortByAddTime(Query $query, bool $desc = true): void
    {
        $query->order('add_time', $desc ? 'desc' : 'asc');
    }

    /**
     * 购物车商品属性 范围查询
     *
     * @param Query $query
     * @param GoodsSpecAttr|null $goodsSpecAttr null 表示无规格属性
     * @return void
     */
    public function scopeByGoodsSpecAttr(Query $query, ?GoodsSpecAttr $goodsSpecAttr): void
    {
        if (empty($goodsSpecAttr)) {
            $query->where('goods_attr', '');
            return;
        }

        $specItemIDs = $goodsSpecAttr->specItemIDs();

        // 需要匹配 正序｜倒序，因为 goods_attr 值可能是 正序 也可能是 倒序
        sort($specItemIDs);
        $aGoodsAttr = implode(self::GOODS_ATTR_SEPARATOR, $specItemIDs);
        rsort($specItemIDs);
        $rGoodsAttr = implode(self::GOODS_ATTR_SEPARATOR, $specItemIDs);

        $query->whereIn('goods_attr', [$aGoodsAttr, $rGoodsAttr]);
    }
}
