<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\ModelName;
use think\db\Query;
use think\Model;

/**
 * 店铺 囤货 基础类
 *
 * @property int $id
 * @property int $shop_goods_id 店铺关联商品ID
 * @property int $order_id 订单ID
 * @property int $shop_id 店铺ID
 * @property int $goods_id 商品ID
 * @property int $option_id 商品项ID
 *
 * @method static Query|static byHavingStock() 有库存 查询范围
 * @see static::scopeByHavingStock()
 *
 * @method static Query|static byAllMultipleOptionHavingStock() 所有多商品项 有库存 查询范围
 * @see static::scopeByAllMultipleOptionHavingStock()
 */
class GoodsShopStock extends Model
{
    use ModelName;

    // 无规格 商品项ID
    const NO_OPTION_GOODS_OPTION_ID = ShopStock::NO_OPTION_GOODS_OPTION_ID;

    // 字段类型或者格式转换
    protected $type = [
        'id'            => 'integer',
        'shop_goods_id' => 'integer', // 店铺关联商品ID
        'shop_id'       => 'integer', // 店铺ID
        'goods_id'      => 'integer', // 商品ID
        'option_id'     => 'integer', // 商品项ID
        'stock'         => 'integer', // 剩余库存
        'lock'          => 'integer', // 锁定库存
    ];

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $alias = static::modelName();
        $query->alias($alias)->where(function (Query $query) use ($alias) {
            $query->whereExists(
                (new GoodsOptionShop)->fetchSql()->whereExp('id', "= `{$alias}`.`option_id`")->column(1)
            )
                ->whereOr('option_id', self::NO_OPTION_GOODS_OPTION_ID);
        });
        unset($alias);
    }

    /**
     * 库存 获取器
     *
     * @param int $value
     * @return int
     */
    protected function getStockAttr(int $value): int
    {
        return max($value, 0);
    }

    /**
     * 锁定库存 获取器
     *
     * @param int $value
     * @return int
     */
    protected function getLockAttr(int $value): int
    {
        return max($value, 0);
    }

    /**
     * 判断 是否为多规格商品
     *
     * @return bool
     */
    public function isMultipleOption(): bool
    {
        return $this->getAttr('option_id') !== self::NO_OPTION_GOODS_OPTION_ID;
    }

    /**
     * 获取 可用库存
     *
     * @return int
     */
    public function getAvailableStock(): int
    {
        return max($this->getStock() - $this->getLock(), 0);
    }

    /**
     * 判断 库存是否足够
     * @param int $quantity
     * @return bool
     */
    public function isStockSufficient(int $quantity = 1): bool
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('quantity must be greater than 0');
        }

        return $this->getAvailableStock() >= $quantity;
    }

    /**
     * 获取 库存
     *
     * @return int
     */
    public function getStock(): int
    {
        return (int)$this->getAttr('stock') ?: 0;
    }

    /**
     * 获取 锁定库存
     *
     * @return int
     */
    public function getLock(): int
    {
        return (int)$this->getAttr('lock') ?: 0;
    }

    /**
     * 有库存 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeByHavingStock(Query $query): void
    {
        $query->where('stock', '>', 0);
    }

    /**
     * 所有 多商品项 有库存 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeByAllMultipleOptionHavingStock(Query $query): void
    {
        $query->where('option_id', '<>', self::NO_OPTION_GOODS_OPTION_ID)
            ->where('stock', '>', 0);
    }
}