<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\Goods;
use think\db\Query;
use think\model\relation\BelongsTo;

/**
 * 商品 分类搜索
 *
 * @method static Query|static ByPriceBetween(?float $min_price = null, ?float $max_price = null) 价格区间 查询范围
 * @see static::scopeByPriceBetween()
 *
 * @method static Query|static SortBy(string $sortBy, bool $desc = true) 排序规则 查询范围
 * @see static::scopeSortBy()
 */
final class GoodsCategorySearch extends \app\internal\model\GoodsCategorySearch
{
    const RELATION_GOODS = 'goods';
    const RELATION_GOODS_LANG_NAMES = Goods::RELATION_GOODS_LANG_NAMES;

    const SORT_BY_RECOMMEND = 'recommend';
    const SORT_BY_SALE_NUM  = 'sale_num';
    const SORT_BY_NEW       = 'new';
    const SORT_BY_PRICE     = 'price';

    const SORT_TYPE_ASC     = 'asc';
    const SORT_TYPE_DESC    = 'desc';

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $alias = $query->getModel()->name ?: class_basename(self::class);
        $query->alias($alias)->whereExists(
            Goods::fetchSql()->whereExp('id', "= `{$alias}`.`goods_id`")->column('id')
        );
        unset($alias);
    }

    /**
     * 是否 单个 店铺商品
     *
     * @return bool
     */
    public function isSingleGoodsShop(): bool
    {
        return $this->getGoodsShopNum() === 1;
    }

    /**
     * 获取 商品名称
     *
     * @param int|null $langID
     * @return string
     */
    public function getGoodsName(?int $langID): string
    {
        if ($langID === null) {
            return $this->getGoods()->goods_name;
        }

        $langName = $this->getGoods()->getGoodsLangNameByLangID($langID);

        return $langName && $langName->goods_name ? $langName->goods_name : '';
    }

    /**
     * 获取 商品缩略图
     *
     * @return string
     */
    public function getGoodsThumbURL(): string
    {
        return $this->getGoods()->thumb_url;
    }

    /**
     * 获取 商品市场价
     *
     * @return float
     */
    public function getMarketPrice(): float
    {
        return $this->getGoods()->market_price;
    }

    /**
     * 获取 展示价格
     *
     * @return float
     */
    public function getDisplayPrice(): float
    {
        return $this->getLowestPrice();
    }

    /**
     * 获取 商品销售价
     *
     * @return float
     */
    public function getShopPrice(): float
    {
        return $this->getGoods()->shop_price;
    }

    /**
     * 获取 商品成本价
     * @return float
     */
    public function getGoodsCostPrice(): float
    {
        return $this->getGoods()->cost_price;
    }

    /**
     * 计算 商品折扣百分比
     *
     * @return float
     */
    public function getDiscountPercent(): float
    {
        return Goods::calculateDiscountPercent(
            $this->getMarketPrice(),
            $this->getLowestPrice()
        );
    }

    /**
     * 获取 商品 是否有规格
     * @return int
     */
    public function getGoodsHasOption(): int
    {
        return $this->getGoods()->hasoption;
    }

    /**
     * 获取 商品来源
     *
     * @return int
     */
    public function getGoodsSource(): int
    {
        return $this->getGoods()->getGoodsSource();
    }

    /**
     * 获取 商品 是否为直播间商品
     *
     * @return int
     */
    public function getGoodsIsLive(): int
    {
        return $this->getGoods()->is_live;
    }

    /**
     * 获取 商品 销售数量
     *
     * @return int
     */
    public function getGoodsSaleNum(): int
    {
        return $this->getGoods()->sale_num;
    }

    /**
     * 获取 商品
     *
     * @return Goods
     * @throws \RuntimeException
     */
    private function getGoods(): Goods
    {
        $goods = $this->getAttr(self::RELATION_GOODS);
        if (!$goods) {
            throw new \RuntimeException('goods association does not exist');
        }

        return $goods;
    }

    /**
     * 关联 商品
     *
     * @return BelongsTo
     */
    public function goods(): BelongsTo
    {
        return $this->belongsTo(Goods::class, 'goods_id', 'id');
    }

    /**
     * 价格 查询范围
     * 按产品 @老俞 要求 价格搜索只搜索 最低价格字段——不考虑最高价格字段 2025.03.14
     *
     * @param Query $query
     * @param float|null $min_price
     * @param float|null $max_price
     * @return void
     */
    public function scopeByPriceBetween(Query $query, ?float $min_price = null, ?float $max_price = null)
    {
        if ($min_price === null && $max_price === null) {
            return;
        }

        if ($min_price !== null) {
            $query->where('lowest_price', '>=', $min_price);
        }

        if ($max_price !== null) {
            $query->where('lowest_price', '<=', $max_price);
        }
    }

    /**
     * 排序规则 查询范围
     *
     * @param Query $query
     * @param string $sortBy
     * @param string $desc
     * @return void
     */
    public function scopeSortBy(Query $query, string $sortBy, bool $desc = true): void
    {
        if (!in_array($sortBy, [self::SORT_BY_RECOMMEND, self::SORT_BY_SALE_NUM, self::SORT_BY_NEW, self::SORT_BY_PRICE])) {
            return;
        }

        $sort = $desc ? self::SORT_TYPE_DESC : self::SORT_TYPE_ASC;

        switch ($sortBy) {
            case self::SORT_BY_RECOMMEND:
                $query->order('recommend', 'asc');
                break;
            case self::SORT_BY_SALE_NUM:
                $query->order('sale_num', $sort);
                break;
            case self::SORT_BY_NEW:
                $query->order('goods_id', $sort);
                break;
            case self::SORT_BY_PRICE:
                $query->order('lowest_price', $sort);
                break;
        }
    }
}
