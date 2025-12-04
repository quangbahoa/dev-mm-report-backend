<?php

namespace app\internal\model;

use app\internal\model\Exceptions\InsufficientStockException;
use app\internal\model\traits\NewModelQuery;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\Exception;
use think\exception\DbException;
use think\exception\PDOException;
use think\Model;

/**
 * 商品选项——sku 基础模型
 *
 * @property-read int $id
 * @property-read int $goods_id 商品ID
 * @property-read string $specs 商品规格项ID组合 以‘_’分割
 * @property-read string $title 商品规格项名称 以‘,’分割
 * @property-read string $sku 商品SKU
 * @property-read float $market_price 商品市场价
 * @property-read float $shop_price 销售价格
 *
 * @method static Query|static whereBySpecAttr(GoodsSpecAttr $specAttr) 商品规格属性 查询范围
 * @see static::scopeWhereBySpecAttr()
 *
 * @method static Query|static orderBySort() 排序 查询范围
 * @see static::scopeOrderBySort()
 */
class GoodsOption extends Model
{
    use NewModelQuery;

    // 规格项拼接分隔符
    const SPECS_SEPARATOR = '_';

    // 只读字段
    protected $readonly = ['id', 'goods_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'           => 'integer',
        'goods_id'     => 'integer', // 商品ID
        'specs'        => 'string',  // 规格项id组合 以‘_’分割
        'title'        => 'string',  // 规格项名称 以‘,’分割
        'sku'          => 'string',  // 商品SKU
        'market_price' => 'float',   // 市场价格
        'shop_price'   => 'float',   // 销售价格
        'weight'       => 'float',   // 重量
        'stock'        => 'integer', // 库存
        'sale'         => 'integer', // 售量
        'sort'         => 'integer', // 排序 升序 小的排序值靠前
    ];

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query)
    {
        $query->where('specs', '<>', '');
    }

    /**
     * @param int $id
     * @param int $quantity
     * @return void
     * @throws Exception
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws PDOException
     */
    public static function decrOptionStock(int $id, int $quantity)
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('quantity must be greater than 0');
        }

        $db = (new static)->db();
        $db->startTrans();
        try {
            /** @var static|null $goodsOption */
            $goodsOption = (new static)->where('id', $id)->lock(true)->find();
            if (!$goodsOption) {
                throw new \RuntimeException('goods option not found');
            }

            if (!$goodsOption->isStockSufficient($quantity)) {
                throw new \RuntimeException('stock insufficient');
            }

            $goodsOption->setDec('stock', $quantity);
            $db->commit();
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * 增加 销售量
     *
     * @throws DataNotFoundException
     * @throws DbException
     * @throws PDOException
     * @throws ModelNotFoundException
     * @throws Exception
     */
    public static function incrSalesVolume(int $id, int $volume): void
    {
        if ($volume <= 0) {
            throw new \InvalidArgumentException('volume must be greater than 0');
        }

        $db = (new self)->db();
        $db->startTrans();
        try {
            /** @var self|null $goods */
            (new self)->where('id', $id)->setInc('sale', $volume);
            $db->commit();
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * 商品规格项 修改器
     *
     * @param string $value
     * @return string
     */
    protected function setSpecsAttr(string $value): string
    {
        $specAttr = GoodsSpecAttr::fromSpecItemIDsStr($value, self::SPECS_SEPARATOR);
        if (!$specAttr) {
            throw new \RuntimeException('specs cannot be empty');
        }

        return $specAttr->toString(self::SPECS_SEPARATOR);
    }

    /**
     * 商品规格项 获取器
     *
     * @param string $value
     * @return string
     */
    protected function getSpecsAttr(string $value): string
    {
        $specAttr = GoodsSpecAttr::fromSpecItemIDsStr($value, self::SPECS_SEPARATOR);
        if (!$specAttr) {
            throw new \RuntimeException('specs cannot be empty');
        }

        return $specAttr->toString(self::SPECS_SEPARATOR);
    }

    /**
     * 减少库存
     * @param int $quantity
     * @return void
     * @throws InsufficientStockException
     */
    public function decrStock(int $quantity)
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('quantity cannot be less than 0');
        }

        $stock = (int)$this->getAttr('stock') - $quantity;
        if ($stock < 0) {
            throw new InsufficientStockException((int)$this->getAttr('stock'));
        }

        $this->setAttr('stock', $stock);
    }

    /**
     * @param int $quantity
     * @return void
     */
    public function incrStock(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('quantity cannot be less than 0');
        }

        $stock = (int)$this->getAttr('stock') + $quantity;
        $this->setAttr('stock', $stock);
    }

    /**
     * 商品市场价 修改器
     *
     * @param float $value
     * @return float
     */
    protected function getMarketPriceAttr(float $value): float
    {
        return max($value, 0.00);
    }

    /**
     * 商品市场价 修改器
     *
     * @param float $value
     * @return float
     */
    protected function setMarketPriceAttr(float $value): float
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('market_price must be greater than 0');
        }

        return $value;
    }

    /**
     * 商品库存 获取器
     *
     * @param int $value
     * @return int
     */
    protected function getStockAttr(int $value): int
    {
        return max($value, 0);
    }

    /**
     * 库存 修改器
     *
     * @param int|null $value
     * @return int
     */
    protected function setStockAttr(?int $value): int
    {
        $value = (int)$value;
        if ($value < 0) {
            throw new \InvalidArgumentException('stock must be greater than 0');
        }

        return $value;
    }

    /**
     * 获取 商品规格属性
     *
     * @return GoodsSpecAttr
     */
    public function getGoodsSpecAttr(): GoodsSpecAttr
    {
        return GoodsSpecAttr::fromSpecItemIDsStr($this->getSpecItemIDsStr(), self::SPECS_SEPARATOR);
    }

    /**
     * 获取 规格项id组合
     *
     * @return string
     */
    public function getSpecItemIDsStr(): string
    {
        return (string)$this->getAttr('specs');
    }

    /**
     * 获取 规格项id
     *
     * @return array
     */
    public function getSpecItemIDs(): array
    {
        return $this->getGoodsSpecAttr()->specItemIDs();
    }

    /**
     * 获取 重量
     *
     * @return float
     */
    public function getGoodsWeight(): float
    {
        return (float)$this->getAttr('weight');
    }

    /**
     * 获取 商品库存
     *
     * @return int
     */
    public function getStock(): int
    {
        return (int)$this->getAttr('stock');
    }

    /**
     * 判断库存是否足够
     *
     * @param int $quantity
     * @return bool
     */
    public function isStockSufficient(int $quantity = 1): bool
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('quantity must be greater than 0');
        }
        return $this->getStock() >= $quantity;
    }

    /**
     * 获取 销售量
     *
     * @return int
     */
    public function getSalesVolume(): int
    {
        return (int)$this->getAttr('sale');
    }

    /**
     * 商品规格属性 查询范围
     *
     * @param Query $query
     * @param string $specs
     * @return void
     */
    public function scopeWhereBySpecAttr(Query $query, GoodsSpecAttr $specsAttr): void
    {
        $specItems = $specsAttr->specItemIDs();
        if (count($specItems) === 1) {
            $query->where('specs', current($specItems));
            return;
        }

        $query->where(function (Query $query) use ($specItems) {
            $query->where(function (Query $query) use ($specItems) {
                sort($specItems);
                $query->where('specs', implode(self::SPECS_SEPARATOR, $specItems));
            })->whereOr(function (Query $query) use ($specItems) {
                rsort($specItems);
                $query->where('specs', implode(self::SPECS_SEPARATOR, $specItems));
            });
        });
    }

    /**
     * 排序 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeOrderBySort(Query $query): void
    {
        $query->order('sort', 'asc')
            ->order('id', 'asc');
    }
}
