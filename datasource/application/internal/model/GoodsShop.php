<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\ModelName;
use app\internal\model\traits\NewModelQuery;
use app\internal\model\traits\scopes\GoodsShopScope;
use think\db\Query;
use think\Model;
use think\model\relation\BelongsTo;
use think\model\relation\HasMany;

/**
 * 店铺关联商品 基础类
 *
 * @property-read int $id
 * @property-read int $goods_id 商品ID
 * @property-read int $shop_id 店铺ID
 * @property-read int $status 状态:1:上架;2:下架;
 * @property-read float $price 价格
 * @property-read int $free_delivery_opened 是否开启免运费:1:开启;0:关闭;
 * @property-read float $free_delivery_threshold_price 免运费起购金额
 * @property-read int $recommend 是否推荐:1:是;2:否;
 * @property-read int $rec_sort 推荐排序 降序 数值越大越靠前
 * @property-read int $sale 销售量
 * @property-read Goods $goods 商品
 */
class GoodsShop extends Model
{
    use GoodsShopScope, NewModelQuery, ModelName;

    const RELATION_GOODS              = 'goods';
    const RELATION_GOODS_OPTION_SHOPS = 'goods_option_shops';

    const STATUS_ON_SALE  = 1;
    const STATUS_OFF_SALE = 2;

    const RECOMMEND_TRUE  = 1;
    const RECOMMEND_FALSE = 2;

    const SPECS_ATTR_TITLE_DEFAULT_SEPARATOR = ';';

    const FREE_DELIVERY_OPENED_FALSE = 0;
    const FREE_DELIVERY_OPENED_TRUE  = 1;

    // 只读字段
    protected $readonly = ['id', 'goods_id', 'shop_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'                            => 'integer',
        'goods_id'                      => 'integer', // 商品id
        'shop_id'                       => 'integer', // 店铺id
        'status'                        => 'integer', // 状态:1:上架;2:下架;
        'price'                         => 'float',   // 价格
        'free_delivery_opened'          => 'integer', // 是否开启免运费:1:开启;0:关闭;
        'free_delivery_threshold_price' => 'float',   // 免运费起购金额
        'recommend'                     => 'integer', // 是否推荐:1:是;2:否;
        'rec_sort'                      => 'integer', // 推荐排序 降序 数值越大越靠前
        'sale'                          => 'integer', // 销售量
    ];

    const GOODS_OPTION_SHOP_INDEX_KEY_OPTION_ID = 'option_id';
    /**
     * @var array<scalar, <scalar, static>>
     */
    protected array $_goodsOptionShopsIndices;

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $alias = static::modelName();
        $query->alias($alias)
            ->where(function (Query $query) use ($alias) {
                $query->whereExists((new Goods())->fetchSql()->whereExp('id', "= `{$alias}`.`goods_id`")->column('1'));
            });
        unset($alias);
    }

    /**
     * 关联商品
     * @return BelongsTo
     */
    public function goods(): BelongsTo
    {
        return $this->belongsTo(Goods::class, 'goods_id', 'id');
    }

    /**
     * 关联 店铺关联商品项
     *
     * @return HasMany
     */
    public function goodsOptionShops(): HasMany
    {
        return $this->hasMany(GoodsOptionShop::class, 'goods_shop_id', 'id');
    }

    /**
     * 是否 在售
     *
     * @return bool
     */
    public function isOnSale(): bool
    {
        if ($this->getAttr('status') !== self::STATUS_ON_SALE) {
            return false;
        }

        return $this->getAttr(self::RELATION_GOODS)->isOnSale();
    }

    /**
     * 是否 免运费
     *
     * @param float $price
     * @return bool
     */
    public function isFreeShippingFee(float $price): bool
    {
        if ($this->getAttr('free_delivery_opened') !== self::FREE_DELIVERY_OPENED_TRUE) {
            return false;
        }

        return $price >= $this->getAttr('free_delivery_threshold_price');
    }

    /**
     * 获取 商品
     * @use GoodsShop::goods()
     *
     * @return Goods
     * @throws \RuntimeException
     */
    protected function getGoods(): Goods
    {
        $goods = $this->getAttr(self::RELATION_GOODS);
        if (!$goods) {
            throw new \RuntimeException('goods association does not exist');
        }

        return $goods;
    }

    /**
     * 获取 $optionID 店铺商品关联项
     *
     * @param int $optionID
     * @return GoodsOptionShop|null
     */
    protected function getGoodsOptionShopByOptionID(int $optionID): ?GoodsOptionShop
    {
        if (!isset($this->_goodsOptionShopsIndices[self::GOODS_OPTION_SHOP_INDEX_KEY_OPTION_ID])) {
            $goodsOptionShops = $this->getGoodsOptionShops();

            $this->_goodsOptionShopsIndices[self::GOODS_OPTION_SHOP_INDEX_KEY_OPTION_ID] = !empty($goodsOptionShops)
                ? array_combine(array_column($goodsOptionShops, 'option_id'), $goodsOptionShops)
                : [];

            unset($goodsOptionShops);
        }

        return $this->_goodsOptionShopsIndices[self::GOODS_OPTION_SHOP_INDEX_KEY_OPTION_ID][$optionID] ?? null;
    }

    /**
     * 获取 关联商品项
     * @use static::goodsOptionShops()
     *
     * @return GoodsOptionShop[]
     */
    protected function getGoodsOptionShops(): array
    {
        return (array)$this->getAttr(self::RELATION_GOODS_OPTION_SHOPS);
    }
}
