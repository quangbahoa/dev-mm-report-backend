<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\ModelName;
use app\internal\model\traits\NewModelQuery;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\Exception;
use think\exception\DbException;
use think\exception\PDOException;
use think\Model;

/**
 * 店铺商品项 基础模型
 *
 * @property int $id
 * @property int $goods_shop_id 商品ID
 * @property int $shop_id 店铺ID
 * @property int $goods_id 商品ID
 * @property int $option_id 商品项ID
 *
 * @method static Query|static byPriceBetween(?float $minPrice = null, ?float $maxPrice = null) 筛选价格区间 查询范围
 * @see static::scopeByPriceBetween()
 */
class GoodsOptionShop extends Model
{
    use NewModelQuery, ModelName;

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'            => 'integer',
        'goods_shop_id' => 'integer', // 店铺关联商品ID
        // 'shop_id'       => 'integer', // 店铺ID
        // 'goods_id'      => 'integer', // 商品ID
        'option_id'     => 'integer', // 商品项ID
        'price'         => 'float',   // 销售价格
        'sale'          => 'int'      // 销量
    ];

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $alias = self::modelName();
        $query->alias($alias)->whereExists(
            (new GoodsOption)->fetchSql()->whereExp('id', "= `{$alias}`.`option_id`")->column('1')
        );
        unset($alias);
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
     * 获取 销售价格
     *
     * @return float
     */
    public function getSalePrice(): float
    {
        return $this->getAttr('price') ?: 0.00;
    }

    /**
     * 获取 销量
     *
     * @return int
     */
    public function getSalesVolume(): int
    {
        return (int)$this->getAttr('sale');
    }

    /**
     * 筛选价格区间 查询范围
     *
     * @param Query $query
     * @param float|null $minPrice
     * @param float|null $maxPrice
     * @return void
     */
    public function scopeByPriceBetween(Query $query, ?float $minPrice = null, ?float $maxPrice = null): void
    {
        if ($minPrice === null && $maxPrice === null) {
            return;
        }

        switch (true) {
            case $minPrice !== null && $maxPrice !== null:
                $query->where('price', 'between', [$minPrice, $maxPrice]);
                break;
            case $minPrice !== null && $maxPrice === null:
                $query->where('price', '>=', $minPrice);
                break;
            case $minPrice === null && $maxPrice !== null:
                $query->where('price', '<=', $maxPrice);
                break;
        }
    }
}
