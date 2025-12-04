<?php
declare(strict_types=1);

namespace app\internal\model\traits\scopes;

use app\internal\model\Goods;
use think\db\Query;

/**
 * 商品 查询范围
 * @phpstan-require-extends Goods
 *
 * @method static Query|static whereByOnSale() 店铺商品上架 查询范围
 * @see static::scopeWhereByOnSale()
 *
 * @method static Query|static whereByGoodsNameMatch(array $keywords) 关键字 查询范围
 * @see static::scopeWhereByGoodsNameMatch()
 *
 * @method static Query|static whereByGoodsOptionEnabled(bool $enabled) 启用商品项 查询范围
 * @see static::scopeWhereByGoodsOptionEnabled()
 *
 * @method static Query|static byOwnedBySelf(bool $selfOperated) 是否自营 查询范围
 * @see static::scopeByOwnedBySelf()
 *
 * @method static Query|static whereByCategory(int $categoryID) 商品分类
 * @see static::scopeWhereByCategory()
 */
trait GoodsScope
{
    /**
     * 店铺商品上架 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByOnSale(Query $query): void
    {
        $query->where(function (Query $query) {
            $query->where('is_recycle', Goods::IS_RECYCLE_FALSE)
                ->where('checked', Goods::CHECKED_NORMAL);
        });
    }

    /**
     * 匹配商品名称 关键字 查询范围
     *
     * @param Query $query
     * @param string[] $keywords
     * @return void
     */
    public function scopeWhereByGoodsNameMatch(Query $query, array $keywords)
    {
        $keywords = array_reduce($keywords, function (array $carry, string $keyword) {
            // 过滤掉 MySQL 特殊字符
            // 使用转译 addcslashes($keyword, '\+\-><\(\)~*:""&\|!') . '*';
            $keyword = trim(preg_replace('/[\+\-><\(\)~*:""&\|!]/', '', $keyword));
            if (!empty($keyword)) {
                $carry[] = "+{$keyword}";
            }
            return $carry;
        }, []);

        if (!empty($keywords)) {
            $query->where('MATCH(goods_name) AGAINST(:keywords IN BOOLEAN MODE)', ['keywords' => implode(' ', $keywords)]);
        }
    }

    /**
     * 启用商品项 查询范围
     *
     * @param Query $query
     * @param bool $enabled
     * @return void
     */
    public function scopeWhereByGoodsOptionEnabled(Query $query, bool $enabled): void
    {
        $query->where('hasoption', $enabled ? Goods::HAS_OPTION_TRUE : Goods::HAS_OPTION_FALSE);
    }

    /**
     * 是否自营 查询范围
     *
     * @param Query $query
     * @param bool $ownedBySelf
     * @return void
     */
    public function scopeByOwnedBySelf(Query $query, bool $ownedBySelf): void
    {
        $query->where('shop_id', $ownedBySelf ? '<>' : '=', self::SUPPLIER_SHOP_ID);
    }

    /**
     * 分类查询
     *
     * @param Query $query
     * @param int $categoryID
     * @return void
     */
    public function scopeWhereByCategory(Query $query, int $categoryID): void
    {
        $query->where('cate_id', $categoryID);
    }
}