<?php
declare(strict_types=1);

namespace app\api\model;

use think\db\Query;

/**
 * 店铺关联商品 搜索(视图)
 *
 * @method static Query|static byShopCategory(int $shopCategoryID) 店铺分类 查询范围
 * @see static::scopeByShopCategory()
 *
 * @method static Query|static byKeywordsMatch(array $keywords) 匹配 关键字 查询范围
 * @see static::scopeByKeywordsMatch()
 *
 * @method static Query|static byPriceBetween(?float $minPrice = null, ?float $maxPrice = null) 价格 查询范围
 * @see static::scopeByPriceBetween()
 *
 * @method static Query|static sortBy(string $sortBy) 排序规则 查询范围
 * @see static::scopeSortBy()
 */
class GoodsShopSearch extends \app\internal\model\GoodsShopSearch
{
    const SORT_NAME_RECOMMEND = 'recommend';
    const SORT_NAME_SALES_VOLUME = 'sales_volume';
    const SORT_NAME_NEW = 'new';
    const SORT_NAME_PRICE_ASC = 'price_asc';
    const SORT_NAME_PRICE_DESC = 'price_desc';

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $alias = static::modelName();
        $query->alias($alias)->whereExists(
            (new GoodsShop())->fetchSql()->whereExp('id', "= `{$alias}`.`goods_shop_id`")->column(1)
        );
        unset($alias);
    }

    /**
     * 店铺分类 查询范围
     *
     * @param Query $query
     * @param int $shopCategoryID
     * @return void
     */
    public function scopeByShopCategory(Query $query, int $shopCategoryID): void
    {
        $query->where('shCate_id', $shopCategoryID);
    }

    /**
     * 匹配 关键字 查询范围
     *
     * @param Query $query
     * @param array $keywords
     * @return void
     */
    public function scopeByKeywordsMatch(Query $query, array $keywords)
    {
        $keywords = array_reduce($keywords, function (array $carry, string $keyword) {
            // 过滤掉 MySQL 特殊字符
            // 使用转译 addcslashes($keyword, '\+\-><\(\)~*:""&\|!') . '*';
            $keyword = trim(preg_replace('/[\+\-><\(\)~*:""&\|!]/', '', $keyword));
            if (!empty($keyword)) {
                $carry[] = "+$keyword*";
            }
            return $carry;
        }, []);

        if (empty($keywords)) {
            return;
        }

        $query->where('MATCH(goods_name, search_keywords) AGAINST(:keywords IN BOOLEAN MODE)', ['keywords' => implode(' ', $keywords)]);
    }

    /**
     * 价格 查询范围
     *
     * @param Query $query
     * @param float|null $minPrice
     * @param float|null $maxPrice
     * @return void
     */
    public function scopeByPriceBetween(Query $query, ?float $minPrice = null, ?float $maxPrice = null): void
    {
        if (is_null($minPrice) && is_null($maxPrice)) {
            return;
        }

        $query->where(function (Query $query) use ($minPrice, $maxPrice) {
            if (!is_null($minPrice)) {
                $query->where('sale_lowest_price', '>=', $minPrice);
            }
            if (!is_null($maxPrice)) {
                $query->where('sale_lowest_price', '<=', $maxPrice);
            }
        });
    }

    /**
     * 排序规则 查询范围
     *
     * @param Query $query
     * @param string $sortBy
     * @return void
     */
    public function scopeSortBy(Query $query, string $sortBy): void
    {
        if (!in_array($sortBy, [self::SORT_NAME_RECOMMEND, self::SORT_NAME_SALES_VOLUME, self::SORT_NAME_NEW, self::SORT_NAME_PRICE_ASC, self::SORT_NAME_PRICE_DESC])) {
            throw new \InvalidArgumentException('排序规则错误');
        }

        switch ($sortBy) {
            case self::SORT_NAME_RECOMMEND:
                $query->order('recommend_sort', 'desc');
                break;
            case self::SORT_NAME_SALES_VOLUME:
                $query->order('sale', 'desc');
                break;
            case self::SORT_NAME_NEW:
                $query->order('goods_shop_id', 'desc');
                break;
            case self::SORT_NAME_PRICE_ASC:
                $query->order('sale_lowest_price', 'asc');
                break;
            case self::SORT_NAME_PRICE_DESC:
                $query->order('sale_lowest_price', 'desc');

        }
    }
}
