<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\NewModelQuery;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\Exception;
use think\exception\DbException;
use think\Model;

/**
 * 店铺囤货 基础模型
 * @property-read int $id 囤货ID
 * @property-read int $shop_id 店铺ID
 * @property-read int $goods_id 商品ID
 * @property-read int $option_id 商品规格ID
 *
 * @method Query|static whereByHasStock() 获取有库存 查询范围
 * @see static::scopeWhereByHasStock()
 *
 * @method Query|static whereByHasLocked() 获取有锁定 查询范围
 * @see static::scopeWhereByHasLocked()
 */
class ShopStock extends Model
{
    use NewModelQuery;

    const NO_OPTION_GOODS_OPTION_ID = 0;

    // 只读字段
    protected $readonly = ['id', 'order_id', 'shop_id', 'goods_id', 'option_id'];

    // 保存自动完成列表
    protected $auto = ['lock'];

    // 字段类型或者格式转换
    protected $type = [
        'id'         => 'integer', // 囤货ID
        'order_id'   => 'integer', // 订单ID
        'shop_id'    => 'integer', // 店铺ID
        'goods_id'   => 'integer', // 商品ID
        'option_id'  => 'integer', // 商品规格ID
        'stock'      => 'integer', // 库存
        'total'      => 'integer', // 总数
        'lock'       => 'integer', // 锁定库存
        'price'      => 'float',   // 购买时的单价
        'created_at' => 'datetime' // 创建时间
    ];

    /**
     * 锁定库存 设置器
     * @param int $value
     * @return int
     */
    protected function setLockAttr(int $value): int
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('locked stock cannot be less than 0');
        }

        if ($value > $this->getAttr('stock')) {
            throw new \InvalidArgumentException('locked stock cannot be greater than stock');
        }

        return $value;
    }

    /**
     * 锁定库存
     *
     * @param int $quantity
     * @return int
     */
    public function lockStock(int $quantity): int
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('quantity cannot be less than 0');
        }
        $availableStock = (int)$this->getAttr('stock') - (int)$this->getAttr('lock');

        $lockQuantity = min($availableStock, $quantity);
        $this->setAttr('lock', $lockQuantity);

        return $lockQuantity;
    }

    /**
     * 释放库存
     *
     * @param int $quantity
     * @return int 释放库存数量
     */
    public function releaseStock(int $quantity): int
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('quantity cannot be less than 0');
        }

        $lockedQuantity = (int)$this->getAttr('lock');

        $releaseQuantity = min($lockedQuantity, $quantity);
        $this->setAttr('lock', $lockedQuantity - $releaseQuantity);

        return $releaseQuantity;
    }


    /**
     * 获取有库存 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByHasStock(Query $query): void
    {
        $query->where('stock', '>', 0);
    }

    /**
     * 获取有锁定 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByHasLocked(Query $query): void
    {
        $query->where('lock', '>', 0);
    }


    /**
     * 锁定库存
     * 需要在事务中执行
     *
     * @param int $shopID 店铺ID
     * @param int $goodsID 商品ID
     * @param int|null $optionID 商品规格ID null 为无规格商品
     * @param int $quantity 锁定库存数量
     * @return int 锁定库存数量
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws Exception
     */
    public static function lockOptionStock(int $shopID, int $goodsID, ?int $optionID, int $quantity): int
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('quantity cannot be less than 0');
        }

        $db = (new ShopStock)->db();
        $db->startTrans();
        try {
            /** @var self[] $shopStocks */
            $shopStocks = (new self)
                ->where('shop_id', $shopID)
                ->where('goods_id', $goodsID)
                ->where('option_id', $optionID)
                ->where('stock', '>=', 0)
                ->order('id', 'asc') // 优先减去最早的库存
                ->lock(true)
                ->select();
            if (empty($shopStocks)) {
                $db->commit();
                return 0;
            }

            foreach ($shopStocks as $shopStock) {
                if ($shopStock->getAvailableStock() <= 0) {
                    continue;
                }

                $decrement = min($quantity, $shopStock->getAvailableStock());
                $shopStock->setInc('lock', $decrement);
                $quantity -= $decrement;
                if ($quantity === 0) {
                    break;
                }
            }
            $db->commit();
            return $quantity;
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * 获取 可用库存
     *
     * @return int
     */
    public function getAvailableStock(): int
    {
        return max($this->getStock() - $this->getLockStock(), 0);
    }

    /**
     * 获取 库存
     *
     * @return int
     */
    public function getStock(): int
    {
        return (int)$this->getAttr('stock');
    }

    /**
     * 获取 锁定库存
     * @return int
     */
    public function getLockStock(): int
    {
        return (int)$this->getAttr('lock');
    }
}