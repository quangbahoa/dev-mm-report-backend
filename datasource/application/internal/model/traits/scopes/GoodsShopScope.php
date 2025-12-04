<?php
declare(strict_types=1);

namespace app\internal\model\traits\scopes;

use app\internal\model\Goods;
use app\internal\model\GoodsOptionShop;
use app\internal\model\GoodsShop;
use think\Db;
use think\db\Query;

/**
 * 商品店铺关联项 查询范围
 * @phpstan-require-extends GoodsShop
 *
 * @method Query|self whereByOnSale() 店铺商品上架 查询范围
 * @see static::scopeWhereByOnSale()
 *
 * @method Query|self whereByMultipleOption(bool $multiple = true) 多规格商品 查询范围
 * @see static::scopeWhereByMultipleOption()
 *
 * @method Query|self whereByGoodsNameMatch(array $goodsNames) 匹配商品名称 关键字 查询范围
 * @see static::scopeWhereByGoodsNameMatch()
 *
 * @method Query|self whereByShopCategory(int $shopCategoryID) 店铺分类 查询范围
 * @see static::scopeWhereByShopCategory()
 *
 * @method Query|self whereByDisplayPriceBetween(?float $minPrice, ?float $maxPrice) 显示价格区间 查询范围
 * @see static::scopeWhereByDisplayPriceBetween()
 *
 * @method Query|self sortByRecommend() 推荐排序 查询范围
 * @see static::scopeSortByRecommend()
 *
 * @method Query|self sortByDisplayPrice(bool $asc = true) 展示价格排序 查询范围
 * @see static::scopeSortByDisplayPrice()
 *
 * @method Query|self withDisplayPrice(string $field) 展示价格排序 查询范围
 * @see static::scopeSortByDisplayPrice()
 */
trait GoodsShopScope
{
    /**
     * 店铺商品上架 查询范围
     * @param Query $query
     * @return void
     */
    public function scopeWhereByOnSale(Query $query): void
    {
        $alias = self::modelName();
        $query->alias($alias)->where(function (Query $query) use ($alias) {
            $query->where('status', GoodsShop::STATUS_ON_SALE)
                ->whereExists(
                    (new Goods)->fetchSql()
                        ->whereByOnSale()
                        ->whereExp('id', "= `{$alias}`.`goods_id`")
                        ->column(1)
                );
        });
    }

    /**
     * 多规格商品 查询范围
     * @param Query $query
     * @param bool $multiple
     * @return void
     */
    public function scopeWhereByMultipleOption(Query $query, bool $multiple = true): void
    {
        $alias = self::modelName();
        $query->alias($alias)->where(function (Query $query) use ($alias, $multiple) {
            $query->whereExists(
                (new Goods())->fetchSql()
                    ->whereByGoodsOptionEnabled($multiple)
                    ->whereExp('id', "= `{$alias}`.`goods_id`")
                    ->column(1)
            );
        });
    }

    /**
     * 匹配商品名称 查询范围
     * @param Query $query
     * @param array $goodsNames
     * @return void
     */
    public function scopeWhereByGoodsNameMatch(Query $query, array $goodsNames)
    {
        $alias = self::modelName();
        $query->alias($alias)->where(function (Query $query) use ($alias, $goodsNames) {
            $query->whereExists(
                (new Goods())->fetchSql()
                    ->whereByGoodsNameMatch($goodsNames)
                    ->whereExp('id', "= `{$alias}`.`goods_id`")
                    ->column(1)
            );
        });
    }

    /**
     * 店铺分类 查询范围
     *
     * @param Query $query
     * @param int $shopCategoryID
     * @return void
     */
    public function scopeWhereByShopCategory(Query $query, int $shopCategoryID): void
    {
        $alias = self::modelName();
        $query->alias($alias)->where(function (Query $query) use ($alias, $shopCategoryID) {
            $query->whereExists(
                (new Goods())->fetchSql()
                    ->where('shcate_id', $shopCategoryID)
                    ->whereExp('id', "= `{$alias}`.`goods_id`")
                    ->column(1)
            );
        });
    }


    /**
     * 显示价格区间 查询范围
     *
     * @param Query $query
     * @param float|null $minPrice
     * @param float|null $maxPrice
     * @return void
     */
    public function scopeWhereByDisplayPriceBetween(Query $query, ?float $minPrice, ?float $maxPrice): void
    {
        if ($minPrice === null && $maxPrice === null) {
            return;
        }
        if ($minPrice < 0 || $maxPrice < 0) {
            throw new \InvalidArgumentException('price must be greater than or equal to 0');
        }

        $alias = self::modelName();
        $query->alias($alias)->where(function (Query $query) use ($alias, $minPrice, $maxPrice) {
            // 无规格商品
            $query->where(function (Query $query) use ($alias, $minPrice, $maxPrice) {
                $query->whereExists(
                    (new Goods())->fetchSql()
                        ->whereByGoodsOptionEnabled(false)
                        ->whereExp('id', "= `{$alias}`.`goods_id`")
                        ->column(1)
                );
                if ($minPrice !== null) {
                    $query->where('price', '>=', $minPrice);
                }
                if ($maxPrice !== null) {
                    $query->where('price', '<=', $maxPrice);
                }
            });

            // 多规格商品
            $query->whereOr(function (Query $query) use ($alias, $minPrice, $maxPrice) {
                $query->whereExists(
                    (new Goods())->fetchSql()
                        ->whereByGoodsOptionEnabled(true)
                        ->whereExp('id', "= `{$alias}`.`goods_id`")
                        ->column(1)
                );
                $query->whereExists((function () use ($alias, $minPrice, $maxPrice) {
                        $query = (new GoodsOptionShop())
                            ->fetchSql()
                            ->group('goods_shop_id')
                            ->whereExp('goods_shop_id', "= `{$alias}`.`id`");
                        if ($minPrice !== null && $maxPrice !== null)
                            $query->having('MIN(price) >= :minPrice AND MIN(price) <= :maxPrice')
                                ->bind(['minPrice' => [$minPrice, \PDO::PARAM_INT], 'maxPrice' => [$maxPrice, \PDO::PARAM_INT]]);
                        elseif ($minPrice !== null) {
                            $query->having('MIN(price) >= :minPrice')->bind(['minPrice' => [$minPrice, \PDO::PARAM_INT]]);
                        } elseif ($maxPrice !== null) {
                            $query->having('MIN(price) <= :maxPrice')->bind(['maxPrice' => [$maxPrice, \PDO::PARAM_INT]]);
                        }
                        return $query->column(1);
                    })()
                );
            });
        });
    }

    /**
     * 推荐排序 查询范围
     * @param Query $query
     * @return void
     */
    public function scopeSortByRecommend(Query $query): void
    {
        $alias = self::modelName();
        $query
            ->field("{$alias}.*")
            ->alias($alias)
            ->join((new Goods())->getTable() . ' `Goods`', "`Goods`.id = `{$alias}`.`goods_id`")
            ->orderRaw("`Goods`.`is_recommend` DESC");
    }

    /**
     * 展示价格排序 查询范围
     * @param Query $query
     * @param bool $asc
     * @return void
     */
    public function scopeSortByDisplayPrice(Query $query, bool $asc = true)
    {
        $goodsShopPricesSQL = (function () {
            $goodsShopSQL = (new GoodsShop)
                ->fetchSql()
                ->whereByMultipleOption(false)
                ->column('`id` as `goods_shop_id`, `price` as `lowest_price`');

            $goodsOptionShopSQL = (function () {
                $alias = GoodsOptionShop::modelName();
                return (new GoodsOptionShop)
                    ->fetchSql()
                    ->alias($alias)
                    ->whereExists(
                        (new GoodsShop)
                            ->fetchSql()
                            ->whereByMultipleOption(true)
                            ->whereExp("id", "= `{$alias}`.`goods_shop_id`")
                            ->column('1')
                    )
                    ->group('goods_shop_id')
                    ->column('`goods_shop_id`, MIN(`price`) as `lowest_price`');
            })();

            return Db::table("({$goodsOptionShopSQL} UNION ALL {$goodsShopSQL})")->alias('goods_shop_prices')->field('`goods_shop_id`, `lowest_price`')->buildSql();
        })();

        $alias = self::modelName();
        $query->alias($alias)
            ->field("{$alias}.*")
            ->join("{$goodsShopPricesSQL} `goods_shop_prices`", "`goods_shop_prices`.`goods_shop_id` = `{$alias}`.`id`")
            ->orderRaw('`goods_shop_prices`.`lowest_price` ' . ($asc ? 'ASC' : 'DESC'));
    }

    public function scopeWithDisplayPrice(Query $query, $field = 'display_price')
    {
        $goodsShopPricesSQL = (function () {
            $goodsShopSQL = (new GoodsShop)
                ->fetchSql()
                ->whereByMultipleOption(false)
                ->column('`id` as `goods_shop_id`, `price` as `lowest_price`');

            $goodsOptionShopSQL = (function () {
                $alias = GoodsOptionShop::modelName();
                return (new GoodsOptionShop)
                    ->fetchSql()
                    ->alias($alias)
                    ->whereExists(
                        (new GoodsShop)
                            ->fetchSql()
                            ->whereByMultipleOption(true)
                            ->whereExp("id", "= `{$alias}`.`goods_shop_id`")
                            ->column('1')
                    )
                    ->group('goods_shop_id')
                    ->column('`goods_shop_id`, MIN(`price`) as `lowest_price`');
            })();

            return Db::table("({$goodsOptionShopSQL} UNION ALL {$goodsShopSQL})")->alias('goods_shop_prices')->field('`goods_shop_id`, `lowest_price` as `display_price`')->buildSql();
        })();

        $alias = self::modelName();
        $query->alias($alias)
            ->field($field)
            ->join("{$goodsShopPricesSQL} `goods_shop_prices`", "`goods_shop_prices`.`goods_shop_id` = `{$alias}`.`id`");
    }
}