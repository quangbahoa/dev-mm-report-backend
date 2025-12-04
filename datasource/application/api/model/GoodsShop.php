<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\Goods;
use app\internal\model\GoodsOption;
use app\internal\model\GoodsOptionShop;
use app\internal\model\GoodsShopStock;
use app\internal\model\GoodsSpec;
use app\internal\model\GoodsSpecAttr;
use app\internal\model\GoodsSpecItem;
use app\internal\model\traits\fetcher\IDFetcher;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\Exception;
use think\exception\DbException;
use think\exception\PDOException;
use think\model\relation\HasMany;

/**
 * 店铺关联商品
 *
 * @property-read int $id
 * @property-read int $goods_id 商品ID
 * @property-read int $shop_id 店铺ID
 * @property-read Goods $goods 商品
 *
 * @method Query|static whereByShopOpened() 店铺开启 查询范围
 * @see static::scopeWhereByShopOpened()
 *
 * @method Query|static whereBySelfDepositPaid() 缴纳自营保证金 查询范围
 * @see static::scopeWhereBySelfDepositPaid()
 *
 * @method Query|static whereByOwnedBySelf(bool $isSelfOperated) 是否自营 查询范围
 * @see static::scopeWhereByOwnedBySelf()
 *
 * @method Query|static whereByRecommend() 商品推荐 查询范围
 * @see static::scopeWhereByRecommend()
 */
final class GoodsShop extends \app\internal\model\GoodsShop
{
    use IDFetcher;

    const RELATION_GOODS_SHOP_STOCKS = 'goods_shop_stocks';
    const RELATION_GOODS_LANG_NAMES  = Goods::RELATION_GOODS_LANG_NAMES;
    const RELATION_GOODS_SPECS       = Goods::RELATION_GOODS_SPECS;
    const RELATION_GOODS_OPTIONS     = Goods::RELATION_GOODS_OPTIONS;

    const FREE_DELIVERY_DESC_DEFAULT_FORMAT = 'Product full %f Free shipping';

    /**
     * 商品项 缓存
     *
     * @var GoodsOption[]
     */
    private array $_goodsOptions;

    const GOODS_OPTION_INDEX_KEY_ID        = 'id';
    const GOODS_OPTION_INDEX_KEY_SPEC_ATTR = 'spec_attr';
    /**
     * @var array<scalar, <scalar, GoodsOption>>
     */
    private array $_goodsOptionsIndices;

    /**
     * 店铺开启 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByShopOpened(Query $query): void
    {
        $alias = self::modelName();

        // 店铺是否开启
        $query->where(function (Query $query) use ($alias) {
            $query->whereExists(
                (new Shops())->fetchSql()->whereByOpened()->whereExp('id', " = `{$alias}`.`shop_id`")->column('1')
            );
        });
    }

    /**
     * 缴纳自营保证金 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereBySelfDepositPaid(Query $query): void
    {
        $alias = self::modelName();
        $query->alias($alias)->where(function (Query $query) use ($alias) {
            $query->whereExists( // 非自营商品
                (new Goods)->fetchSql()->byOwnedBySelf(false)->whereExp('id', " = `{$alias}`.`goods_id`")->column('1')
            )->whereOr(function (Query $query) use ($alias) {
                $query->whereExists( // 缴纳自营保证金
                    (new ShopAdmin())->fetchSql()->whereBySelfDepositPaid(true)->whereExp('shop_id', " = `{$alias}`.`shop_id`")->column('1')
                );
                $query->whereExists( // 自营商品
                    (new Goods)->fetchSql()->byOwnedBySelf(true)->whereExp('id', " = `{$alias}`.`goods_id`")->column('1')
                );
            });
        });
    }

    /**
     * 是否自营 查询范围
     *
     * @param Query $query
     * @param bool $ownedBySelf
     * @return void
     */
    public function scopeWhereByOwnedBySelf(Query $query, bool $ownedBySelf = true): void
    {
        $alias = self::modelName();
        $query->alias($alias)->where(function (Query $query) use ($alias, $ownedBySelf) {
            $query->whereExists(
                (new Goods)->fetchSql()->byOwnedBySelf($ownedBySelf)->whereExp('id', "= `{$alias}`.`goods_id`")->column('1')
            );
        });
    }

    /**
     * 商品推荐 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByRecommend(Query $query): void
    {
        $query->where("recommend", self::RECOMMEND_TRUE)
            ->order("rec_sort", 'desc');
    }

    /**
     * 增加 店铺关联商品销量
     * @param int $id
     * @param GoodsSpecAttr|null $specAttr
     * @param int $volume
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws Exception
     * @throws ModelNotFoundException
     * @throws PDOException
     */
    public static function incrSalesVolume(int $id, ?GoodsSpecAttr $specAttr, int $volume)
    {
        if ($volume <= 0) {
            throw new \InvalidArgumentException('quantity must be greater than 0');
        }

        $db = (new self)->db();
        $db->startTrans();
        try {
            /** @var self $goodsShop */
            $goodsShop = (new self)->where('id', $id)->find();
            if (!$goodsShop) {
                throw new \InvalidArgumentException('goods is not found');
            }
            //店铺商品表销量
            $goodsShop->setInc('sale', $volume);

            $db->commit();
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }

        // 增加店铺销量
        Shops::incrSalesVolume($goodsShop->shop_id, $volume);

        // 增加商品销量
        Goods::incrSalesVolume($goodsShop->goods_id, $volume);

        // 获取商品规格属性对应的商品项
        if ($specAttr !== null) {
            $goodsOption = $goodsShop->getGoodsOptionBySpecAttr($specAttr);
            if (!$goodsOption) {
                throw new \InvalidArgumentException('goods option is not found');
            }

            $goodsOptionShop = $goodsShop->getGoodsOptionShopByOptionID($goodsOption->id);
            if ($goodsOptionShop) {
                // 增加店铺商品项销量
                GoodsOptionShop::incrSalesVolume($goodsOptionShop->id, $volume);
            }
            // 增加商品规格属性销量
            GoodsOption::incrSalesVolume($goodsOption->id, $volume);
        }
    }

    /**
     * 获取 店铺关联商品
     *
     * @param int $shopID
     * @param int $goodsID
     * @return self
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function fetchShopByGoods(int $shopID, int $goodsID): ?self
    {
        return (new GoodsShop)->where('shop_id', $shopID)
            ->where('goods_id', $goodsID)
            ->find();
    }

    /**
     * 获取 店铺推荐商品
     *
     * @param int $shopID
     * @param int $rows
     * @return self[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchShopListByRecommend(int $shopID, int $rows = 10): array
    {
        if ($rows <= 0) {
            throw new \InvalidArgumentException('rows must be greater than 0');
        }
        return (new self)
            ->whereByOnSale()
            ->where('shop_id', $shopID)
            ->limit($rows)
            ->select();
    }

    /**
     * 是否 多规格商品
     *
     * @return bool
     */
    public function isMultipleOption(): bool
    {
        return $this->goods->isGoodsOptionEnabled();
    }

    /**
     * 是否 自营商品
     *
     * @return bool
     */
    public function isOwnedBySelf(): bool
    {
        return $this->getGoods()->isOwnedBySelf();
    }

    /**
     * 是否 供货商商品
     *
     * @return bool
     */
    public function isBelongsToSupplier(): bool
    {
        return $this->getGoods()->isBelongsToSupplier();
    }

    /**
     * 检查 商品规格属性
     *
     * @param GoodsSpecAttr|null $specAttr null 表示无规格属性
     * @return bool
     */
    public function checkSpecAttr(?GoodsSpecAttr $specAttr): bool
    {
        // 无规格商品 $specAttr 为空
        if (!$this->isMultipleOption() && !$specAttr) {
            return true;
        }

        // 多规格商品 $specAttr 不为空
        if ($this->isMultipleOption() && $specAttr) {
            // 验证 商品规格属性
            return $this->hasGoodsOptionBySpecAttr($specAttr);
        }

        return false;
    }

    /**
     * 获取 商品规格属性 商品项缩略图
     *
     * @param GoodsSpecAttr|null $specAttr null 表示无规格属性
     * @return string
     */
    public function getSpecAttrThumbURL(?GoodsSpecAttr $specAttr = null): string
    {
        // 无规格
        if (empty($specAttr)) {
            return $this->getGoods()->thumb_url;
        }

        // 多规格
        // 此处不需要判断店铺是否存在规格项，
        // 因为店铺可能已经下架了商品项，但是购物车还要展示
        // 直接从 goods 获取
        $goodsOption = $this->getGoods()->getGoodsOptionByGoodsSpecAttr($specAttr);
        if (!$goodsOption) {
            return '';
        }

        return $this->getGoods()->getGoodsOptionThumbURL($goodsOption->id) ?: $this->getGoods()->thumb_url;
    }

    /**
     * 获取 显示价格
     *
     * @return float
     */
    public function getDisplayPrice(): float
    {
        // 显示 最低价
        return $this->getLowestSalePrice();
    }

    /**
     * 获取 最低销售价格
     * 多规格商品 取最低销售价格
     *
     * @return float
     */
    public function getLowestSalePrice(): float
    {
        // 无规格商品
        if (!$this->isMultipleOption()) {
            return $this->getAttr('price');
        }

        // 多规格商品
        $goodsOptionShops = $this->getGoodsOptionShops();

        // 获取不到 商品规格项
        if (empty($goodsOptionShops)) {
            return $this->getAttr('price');
        }

        if (count($goodsOptionShops) === 1) {
            return current($this->getGoodsOptionShops())->getSalePrice();
        }

        return min(...array_map(
            fn(GoodsOptionShop $goodsOptionShop) => $goodsOptionShop->getSalePrice(),
            $this->getGoodsOptionShops()
        ));
    }

    /**
     * 获取 商品规格属性 销售价格
     *
     * @param GoodsSpecAttr|null $specAttr null 表示无规格属性
     * @return float
     * @throws \InvalidArgumentException
     */
    public function getSpecAttrSalePrice(?GoodsSpecAttr $specAttr): float
    {
        // 无规格商品
        if (!$this->isMultipleOption() && empty($specAttr)) {
            return $this->getAttr('price');
        }

        // 多规格商品
        if ($this->isMultipleOption() && !empty($specAttr)) {
            // 通过 $specAttr 获取 $goodsOption
            $goodsOption = $this->getGoodsOptionBySpecAttr($specAttr);
            if ($goodsOption) {
                return $this->getGoodsOptionShopByOptionID($goodsOption->id)->getSalePrice();
            }
        }

        // 商品规格属性 错误
        throw new \InvalidArgumentException('Invalid product specification attributes');
    }

    /**
     * 计算 税点价格
     *
     * @param float $price
     * @return float
     */
    public function calculateTaxFee(float $price): float
    {
        return $this->getGoods()->calculateTaxFree($price);
    }

    /**
     * 获取 商品规格属性 重量
     *
     * @param GoodsSpecAttr|null $specAttr null 表示无规格属性
     * @return float
     */
    public function getSpecAttrWeight(?GoodsSpecAttr $specAttr = null): float
    {
        // 无规格商品
        if (!$this->isMultipleOption() && empty($specAttr)) {
            return $this->getGoods()->weight;
        }

        // 多规格商品
        if ($this->isMultipleOption() && !empty($specAttr)) {
            $goodsOption = $this->getGoodsOptionBySpecAttr($specAttr);
            if ($goodsOption) {
                return $goodsOption->getGoodsWeight();
            }
        }

        // 商品规格属性 错误
        throw new \InvalidArgumentException('Invalid product specification attributes');
    }

    /**
     * 获取 免运费描述格式化
     *
     * @param callable(float $freeDeliveryThresholdPrice): (string)|null $formatter
     * @return string
     */
    public function freeFreeShippingFeeDescFormat(?callable $formatter = null): string
    {
        if ($this->getAttr('free_delivery_opened') !== self::FREE_DELIVERY_OPENED_TRUE) {
            return '';
        }

        $formatter = $formatter ?? [$this, 'freeShippingFeeDescDefaultFormatter'];
        return $formatter($this->getAttr('free_delivery_threshold_price'));
    }

    /**
     * 获取 免运费描述格式化默认实现
     *
     * @param float $freeDeliveryThresholdPrice
     * @return string
     */
    private function freeShippingFeeDescDefaultFormatter(float $freeDeliveryThresholdPrice): string
    {
        return sprintf(self::FREE_DELIVERY_DESC_DEFAULT_FORMAT, $freeDeliveryThresholdPrice);
    }

    /**
     * 获取 总库存
     *
     * @return int
     */
    public function getAllStock(): int
    {
        // 商品下架，库存为 0
        if (!$this->isOnSale()) {
            return 0;
        }

        // 无规格商品
        if (!$this->isMultipleOption()) {
            return $this->getSpecAttrStock();
        }

        // 开启商品项
        // Goods 上架状态 商品库存 + 店铺库存——囤货， 否则只返回 店铺库存
        $goodsOptionStock = $this->getGoods()->isOnSale()
            ? array_reduce(
                $this->getGoodsOptions(),
                fn($carry, GoodsOption $goodsOption) => $carry + $goodsOption->getStock(),
                0
            )
            : 0;

        return $goodsOptionStock + $this->getGoodsShopStockAllGoodsOptionQuantity();
    }

    /**
     * 获取 商品规格属性 库存
     *
     *
     * @param GoodsSpecAttr|null $specAttr null 表示无规格属性
     * @return int
     */
    public function getSpecAttrStock(?GoodsSpecAttr $specAttr = null): int
    {
        // 商品下架, 库存为 0
        if (!$this->isOnSale()) {
            return 0;
        }

        // 无规格商品
        if (!$this->isMultipleOption() && empty($specAttr)) {
            // Goods 上架状态 商品库存 + 店铺库存——囤货，否则只返回 店铺库存
            // 店铺库存
            $shopStock = $this->getGoodsShopStockNotOptionQuantity();
            return $this->getGoods()->isOnSale()
                ? $this->getGoods()->total + $shopStock
                : $shopStock;
        }

        // 多规格商品
        if ($this->isMultipleOption() && !empty($specAttr)) {
            $goodsOption = $this->getGoodsOptionBySpecAttr($specAttr);
            if (!$goodsOption) {
                return 0;
            }

            $shopStock = $this->getGoodsShopStockGoodsOptionQuantityByOptionID($goodsOption->id);
            // Goods 上架状态 商品库存 + 店铺库存——囤货，否则只返回 店铺库存
            return $this->getGoods()->isOnSale()
                ? $goodsOption->getStock() + $shopStock
                : $shopStock;
        }

        return 0;
    }

    /**
     * 判断 商品规格属性 库存是否足够
     *
     * @param GoodsSpecAttr|null $specAttr null 表示无规格属性
     * @param int $quantity
     * @return bool
     */
    public function isSpecAttrStockSufficient(?GoodsSpecAttr $specAttr = null, int $quantity = 1): bool
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('quantity must be greater than 0');
        }

        return $this->getSpecAttrStock($specAttr) >= $quantity;
    }

    /**
     * 获取 商品规格属性 标题 字符串
     * 返回 颜色:白色;尺寸:M 或者 ''
     *
     * @param GoodsSpecAttr|null $specAttr
     * @return string
     */
    public function getSpecAttrTitle(?GoodsSpecAttr $specAttr = null): string
    {
        if (!$specAttr) {
            return '';
        }

        $goodsSpecAttrTitle = '';
        $goodsSpecs         = $this->getGoodsSpecs();
        foreach ($specAttr->specItemIDs() as $specItemID) {
            foreach ($goodsSpecs as $goodsSpec) {
                $goodsSpecItem = $goodsSpec->getSpecItemByItemID($specItemID);
                if (!$goodsSpecItem) {
                    continue;
                }

                $goodsSpecAttrTitle .= "{$goodsSpec->title}:{$goodsSpecItem->title};";
            }
        }
        return rtrim($goodsSpecAttrTitle, ';');
    }

    /**
     * 获取 商品规格属性 规格项标题 字符串
     *
     * @param GoodsSpecAttr|null $specAttr null 表示无规格属性
     * @param string $separator
     * @return string
     */
    public function getSpecAttrSpecItemsTitle(?GoodsSpecAttr $specAttr = null, string $separator = self::SPECS_ATTR_TITLE_DEFAULT_SEPARATOR): string
    {
        if (!$specAttr) {
            return '';
        }

        return implode($separator, array_map(
            fn($goodsSpecItem) => $goodsSpecItem->title,
            $this->getGoodsSpecItemsBySpecAttr($specAttr)
        ));
    }


    /**
     * 获取 商品规格属性 规格项列表
     *
     * @param GoodsSpecAttr|null $specAttr null 表示无规格属性
     * @return GoodsSpecItem[]
     */
    private function getGoodsSpecItemsBySpecAttr(?GoodsSpecAttr $specAttr = null): array
    {
        if (empty($specAttr)) {
            return [];
        }

        // 多规格
        // 此处不需要判断店铺是否存在规格项，
        // 因为店铺可能已经下架了商品项，但是购物车还要展示
        // 直接从 goods 获取
        $goodsOption = $this->getGoods()->getGoodsOptionByGoodsSpecAttr($specAttr);
        if (!$goodsOption) {
            return [];
        }

        return $this->getGoods()->getGoodsSpecItemsBySpecItemIDs(...$goodsOption->getSpecItemIDs());
    }

    /**
     * 获取 商品规格列表
     *
     * @return GoodsSpec[]
     */
    public function getGoodsSpecs(): array
    {
        // 无规格商品
        if (!$this->isMultipleOption()) {
            return [];
        }

        return $this->getGoods()->getGoodsSpecs();
    }

    /**
     * 按 $optionID 获取 规格项列表
     *
     * @param int $optionID
     * @return GoodsSpecItem[]
     */
    public function getGoodsSpecItemsByOptionID(int $optionID): array
    {
        $goodsOption = $this->getGoodsOptionByOptionID($optionID);
        if (!$goodsOption) {
            return [];
        }

        return $this->getGoods()->getGoodsSpecItemsBySpecItemIDs(...$goodsOption->getSpecItemIDs());
    }

    /**
     * 是否 存在 商品规格属性 商品项
     *
     * @param array $specAttr
     * @return bool
     */
    private function hasGoodsOptionBySpecAttr(GoodsSpecAttr $specAttr): bool
    {
        return (bool)$this->getGoodsOptionBySpecAttr($specAttr);
    }

    /**
     * 获取 商品规格属性 商品项
     *
     * @param GoodsSpecAttr $specAttr
     * @return GoodsOption|null
     */
    private function getGoodsOptionBySpecAttr(GoodsSpecAttr $specAttr): ?GoodsOption
    {
        if (!isset($this->_goodsOptionsIndices[self::GOODS_OPTION_INDEX_KEY_SPEC_ATTR])) {
            $goodsOptions = $this->getGoodsOptions();

            $this->_goodsOptionsIndices[self::GOODS_OPTION_INDEX_KEY_SPEC_ATTR] = !empty($goodsOptions)
                ? array_combine(
                    array_map(
                        fn(GoodsOption $goodsOption) => $goodsOption->getGoodsSpecAttr()->toString(),
                        $goodsOptions
                    ),
                    $goodsOptions
                )
                : [];

            unset($goodsOptions);
        }

        return $this->_goodsOptionsIndices[self::GOODS_OPTION_INDEX_KEY_SPEC_ATTR][$specAttr->toString()] ?? null;
    }

    /**
     * 获取 $optionID 商品项
     *
     * @param int $optionID
     * @return GoodsOption|null
     */
    public function getGoodsOptionByOptionID(int $optionID): ?GoodsOption
    {
        if (!isset($this->_goodsOptionsIndices[self::GOODS_OPTION_INDEX_KEY_ID])) {
            $goodsOptions = $this->getGoodsOptions();

            $this->_goodsOptionsIndices[self::GOODS_OPTION_INDEX_KEY_ID] = !empty($goodsOptions)
                ? array_combine(array_column($goodsOptions, 'id'), $goodsOptions)
                : [];

            unset($goodsOptions);
        }

        return $this->_goodsOptionsIndices[self::GOODS_OPTION_INDEX_KEY_ID][$optionID] ?? null;
    }

    /**
     * 获取 商品项列表
     *
     * @return GoodsOption[]
     */
    public function getGoodsOptions(): array
    {
        // 无规格商品
        if (!$this->isMultipleOption()) {
            return [];
        }

        if (!isset($this->_goodsOptions)) {
            $goodsOptionShops = $this->getGoodsOptionShops();

            $this->_goodsOptions = !empty($goodsOptionShops)
                ? $this->getGoods()->getGoodsOptionsByOptionIDs(...array_column($goodsOptionShops, 'option_id'))
                : [];

            unset($goodsOptionShops);
        }

        return $this->_goodsOptions;
    }

    /**
     * 获取 $optionID 店铺商品关联项ID
     *
     * @param int $optionID
     * @return int
     */
    public function getShopGoodsOptionIDByOptionID(int $optionID): int
    {
        $goodsOptionShop = $this->getGoodsOptionShopByOptionID($optionID);
        return $goodsOptionShop ? $goodsOptionShop->id : 0;
    }

    /**
     * 获取 店铺商品库存 无规格 数量——囤货
     *
     * @return int
     */
    private function getGoodsShopStockNotOptionQuantity(): int
    {
        $notOptionGoodsShopStocks = array_filter(
            $this->getGoodsShopStocks(),
            fn(GoodsShopStock $goodsShopStock) => !$goodsShopStock->isMultipleOption()
        );

        return array_reduce(
            $notOptionGoodsShopStocks,
            fn($carry, GoodsShopStock $goodsShopStock) => $carry + $goodsShopStock->getAvailableStock(),
            0
        );
    }

    /**
     * 获取 店铺商品库存 商品项 总数量——囤货
     *
     * @return int
     */
    private function getGoodsShopStockAllGoodsOptionQuantity(): int
    {
        $multipleOptionGoodsShopStocks = array_filter(
            $this->getGoodsShopStocks(),
            (function () {
                $goodsOptions   = $this->getGoodsOptions();
                $goodsOptionIDs = array_column($goodsOptions, 'id');

                return fn(GoodsShopStock $goodsShopStock) => $goodsShopStock->isMultipleOption() && in_array($goodsShopStock->option_id, $goodsOptionIDs);
            })()
        );

        return array_reduce(
            $multipleOptionGoodsShopStocks,
            fn($carry, GoodsShopStock $goodsShopStock) => $carry + $goodsShopStock->getAvailableStock(),
            0
        );
    }

    /**
     * 获取 $optionID 店铺商品库存数量——囤货
     *
     * @param int $optionID
     * @return int
     */
    private function getGoodsShopStockGoodsOptionQuantityByOptionID(int $optionID): int
    {
        $goodsShopStocks = array_filter(
            $this->getGoodsShopStocks(),
            fn(GoodsShopStock $goodsShopStock) => $goodsShopStock->isMultipleOption() && $goodsShopStock->option_id === $optionID
        );

        return array_reduce(
            $goodsShopStocks,
            fn($carry, GoodsShopStock $goodsShopStock) => $carry + $goodsShopStock->getAvailableStock(),
            0
        );
    }

    /**
     * 获取 囤货列表
     * @use static::goodsShopStocks()
     *
     * @return GoodsShopStock[]
     */
    private function getGoodsShopStocks(): array
    {
        $goodsShopStocks = $this->getAttr(self::RELATION_GOODS_SHOP_STOCKS);
        if (empty($goodsShopStocks)) {
            return [];
        }

        return $goodsShopStocks;
    }

    /**
     * 囤货关联
     *
     * @return HasMany
     */
    public function goodsShopStocks(): HasMany
    {
        return $this->hasMany(GoodsShopStock::class, 'goods_shop_id', 'id')
            /** @use GoodsShopStock::scopeByHavingStock() */
            ->byHavingStock();
    }
}
