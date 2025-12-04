<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\Exceptions\InsufficientStockException;
use app\internal\model\traits\ModelName;
use app\internal\model\traits\NewModelQuery;
use app\internal\model\traits\scopes\GoodsScope;
use Exception;
use think\db\Query;
use think\exception\PDOException;
use think\Model;
use think\model\relation\HasMany;
use think\model\relation\HasOne;

/**
 * 商品 基础模型
 *
 * @property-read int $id
 * @property-read int $shop_id 店铺 ID, 进货平台:0
 * @property-read string $goods_name 商品名称
 * @property-read int $cate_id 平台分类ID
 * @property-read string $thumb_url 商品缩略图
 * @property-read float $market_price 市场价格
 * @property-read float $shop_price 销售价格 店铺价
 * @property-read float $cost_price 成本价
 * @property-read float $min_price 商品最小区间价格
 * @property-read float $max_price 商品最大区间价格
 * @property-read float $tax_rate 税点
 * @property-read string $sku sku
 * @property-read int $total 库存
 * @property-read float $weight 商品重量
 * @property-read string $search_keywords 搜索关键词
 * @property-read int $hasoption 是否有规格; 0:否;1:是;
 * @property-read string $icon_id 商品iconID
 * @property-read int $is_live 是否为直播间商品
 * @property-read int $sale_num 销售数量
 * @property-read int $zonghe_lv 商品综合率
 * @property-read int $is_recycle 是否放进回收站; 0:否;1:是;
 * @property-read int $is_recommend 是否推荐
 *
 * @property-read GoodsLangName[] $goods_lang_names 商品多语言名称
 * @see static::goodsLangNames()
 * @property-read GoodsDetail $goods_detail 商品详情
 * @see static::goodsDetail()
 * @property-read GoodsLang[] $goods_langs 商品多语言
 * @property-read GoodsSpec[] $goods_specs 商品规格
 * @property-read GoodsOption[] $goods_options 商品规格项
 * @property-read GoodsPic[] $goods_pics 商品图片
 */
class Goods extends Model
{
    use GoodsScope, NewModelQuery, ModelName;

    const RELATION_GOODS_LANG_NAMES = 'goods_lang_names';
    const RELATION_GOODS_DETAIL     = 'goods_detail';
    const RELATION_GOODS_LANGS      = 'goods_langs';
    const RELATION_GOODS_SPECS      = 'goods_specs';
    const RELATION_GOODS_OPTIONS    = 'goods_options';
    const RELATION_GOODS_PICS       = 'goods_pics';

    // 进货平台 店铺 ID
    const SUPPLIER_SHOP_ID = 0;

    const CAN_COD_TRUE  = 1;
    const CAN_COD_FALSE = 2;

    const IS_RECYCLE_FALSE = 0;
    const IS_RECYCLE_TRUE  = 1;

    const CHECKED_AUDITING  = 0; // 待审核
    const CHECKED_NORMAL    = 1; // 正常
    const CHECKED_VIOLATION = 2; // 违规
    const CHECKED_OFFLINE   = 6; // 后台下架

    const HAS_OPTION_FALSE = 0;
    const HAS_OPTION_TRUE  = 1;

    const LEIXING_SELF_OPERATED = 1;
    const LEIXING_MERCHANT      = 2;
    const LEIXING_SUPPLIER      = 3;

    const IS_LIVE_FALSE = 0;
    const IS_LIVE_TRUE  = 1;

    const ICON_ID_SEPARATOR = ',';

    // 数据废弃字段
    protected $disuse = ['brand_id', 'goods_desc', 'parameter'];

    // 只读字段
    protected $readonly = ['id'];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;

    // 创建时间字段
    protected $createTime = 'addtime';

    // 更新时间字段
    protected $updateTime = false;

    // 字段类型或者格式转换
    protected $type = [
        'id'              => 'integer',
        'shop_id'         => 'integer', // 店铺 ID, 进货平台:0
        'goods_name'      => 'string',  // 商品名称
        'cate_id'         => 'integer', // 平台分类ID
        'shcate_id'       => 'integer', // 商家分类ID
        'thumb_url'       => 'string',  // 商品缩略图
        'can_cod'         => 'integer', // 是否可以cod 1是 2否;
        'market_price'    => 'float',   // 市场价格
        'shop_price'      => 'float',   // 销售价格 店铺价
        'cost_price'      => 'float',   // 成本价
        'min_price'       => 'float',   // 商品最小区间价格
        'max_price'       => 'float',   // 商品最大区间价格
        // 'zs_price'        => 'float',   // 展示价格
        'tax_rate'        => 'float',   // 税点
        'sku'             => 'string',  // sku
        'weight'          => 'float',   // 重量
        'search_keywords' => 'string',  // 搜索关键词
        'total'           => 'integer', // 总库存
        'hasoption'       => 'integer', // 是否有规格; 0:否;1:是;
        'leixing'         => 'integer', // 类型1：自营  2：商家 3、供货商
        'checked'         => 'integer', // 审核状态； 0:待审核;1:正常;2:违规;6后台下架;
        'is_recycle'      => 'integer', // 是否放进回收站; 0:否;1:是;
        'is_recommend'    => 'integer', // 是否推荐
        'icon_id'         => 'string',  // 商品iconID
        'is_live'         => 'integer', // 是否为直播间商品
        'sale_num'        => 'integer', // 销售数量
        'zonghe_lv'       => 'integer', // 商品综合率
    ];

    const GOODS_LANG_NAMES_INDEX_KEY_LANG_ID = 'lang_id';
    /**
     * @var array<string, array<scalar, static>>
     */
    protected array $_goodsLangNamesIndices;

    const GOODS_LANGS_INDEX_KEY_LANG_ID = 'lang_id';
    /**
     * @var array<string, array<scalar, static>>
     */
    protected array $_goodsLangsIndices;

    const GOODS_OPTIONS_INDEX_KEY_ID         = 'id';
    const GOODS_OPTIONS_INDEX_KEY_SPEC_ITEMS = 'spec_items';
    /**
     * @var array<string, array<scalar, static>>
     */
    protected array $_goodsOptionsIndices;

    /**
     * 全局查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $query->field((new static())->disuse, true);
    }

    /**
     * 增加 销售量
     *
     * @throws PDOException
     * @throws \think\Exception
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
            (new self)->where('id', $id)->setInc('sale_num', $volume);
            $db->commit();
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * 关联 多语言 商品名称
     *
     * @return HasMany
     */
    public function goodsLangNames(): HasMany
    {
        return $this->hasMany(GoodsLangName::class, 'goods_id', 'id');
    }

    /**
     * 关联 商品详情
     *
     * @return HasOne
     */
    public function goodsDetail(): HasOne
    {
        return $this->hasOne(GoodsDetail::class, 'goods_id', 'id');
    }

    /**
     * 关联 商品图片
     *
     * @return HasMany
     */
    public function goodsPics(): HasMany
    {
        return $this->hasMany(GoodsPic::class, 'goods_id', 'id')
            ->order('sort asc,id asc');
    }

    /**
     * 商品库存 获取器
     *
     * @param int $value
     * @return int
     */
    protected function getTotalAttr(int $value): int
    {
        return max($value, 0);
    }

    /**
     * 商品库存 修改器
     *
     * @param int $value
     * @return int
     */
    protected function setTotalAttr(int $value): int
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('goods stock cannot be less than 0');
        }

        return $value;
    }

    /**
     * 商品图标ID 获取器
     *
     * @param string $value
     * @return string
     */
    protected function getIconIdAttr(string $value): string
    {
        return self::normalizeIconID($value);
    }

    /**
     * 商品图标ID 修改器
     *
     * @param string $value
     * @return string
     */
    protected function setIconIdAttr(string $value): string
    {
        return self::normalizeIconID($value);
    }

    /**
     * 减少 商品库存
     *
     * @param int $quantity
     * @return void
     * @throws InsufficientStockException
     */
    public function decrStock(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('quantity must be greater than 0');
        }
        $stock = (int)$this->getAttr('total') - $quantity;
        if ($stock < 0) {
            throw new InsufficientStockException($this->getAttr('total'));
        }

        $this->setAttr('total', $stock);
    }

    /**
     * 增加 商品库存
     *
     * @param int $quantity
     * @return void
     */
    public function incrStock(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('quantity must be greater than 0');
        }
        $stock = (int)$this->getAttr('total') + $quantity;

        $this->setAttr('total', $stock);
    }

    /**
     * 是否 上架
     *
     * @return bool
     */
    public function isOnSale(): bool
    {
        if ($this->getAttr('is_recycle') !== self::IS_RECYCLE_FALSE) {
            return false;
        }

        if ($this->getAttr('checked') !== self::CHECKED_NORMAL) {
            return false;
        }

        return true;
    }

    /**
     * 是否 启用商品项
     *
     * @return bool
     */
    public function isGoodsOptionEnabled(): bool
    {
        return $this->getAttr('hasoption') === self::HAS_OPTION_TRUE;
    }

    /**
     * 是否 放入回收站
     *
     * @return bool
     */
    public function isRecycled(): bool
    {
        return $this->getAttr('is_recycle') === self::IS_RECYCLE_TRUE;
    }

    /**
     * 是否 自营商品
     *
     * @return bool
     */
    public function isOwnedBySelf(): bool
    {
        return $this->getAttr('shop_id') !== self::SUPPLIER_SHOP_ID;
    }

    /**
     * 是否 供货商商品
     *
     * @return bool
     */
    public function isBelongsToSupplier(): bool
    {
        return $this->getAttr('shop_id') === self::SUPPLIER_SHOP_ID;
    }

    /**
     * 获取 多语言 商品名称
     * @param int|null $langID
     * @return string
     */
    public function getGoodsLangName(?int $langID): string
    {
        if (!$langID) {
            return $this->getAttr('goods_name');
        }

        $langName = $this->getGoodsLangNameByLangID($langID);
        return $langName && $langName->goods_name ? $langName->goods_name : $this->getAttr('goods_name');
    }

    /**
     * 计算 税点价格
     *
     * @param float $price
     * @return float
     */
    public function calculateTaxFree(float $price): float
    {
        if ($price <= 0) {
            return 0.00;
        }

        if ($this->getAttr('tax_rate') === 0.00) {
            return 0.00;
        }

        return (float)bcmul((string)$price, (string)$this->getAttr('tax_rate'), 2) / 100;
    }

    /**
     * 获取 多语言 商品描述
     *
     * @param int|null $langID
     * @return string
     */
    public function getGoodsLangDescription(?int $langID): string
    {
        /** @var GoodsDetail $goodsDetail */
        $goodsDetail = $this->getAttr(self::RELATION_GOODS_DETAIL);

        if (!$langID) {
            return (string)$goodsDetail->goods_desc;
        }

        $goodsLangs = $this->getGoodsLangByLangID($langID);

        return $goodsLangs && $goodsLangs->goods_desc ? $goodsLangs->goods_desc : (string)$goodsDetail->goods_desc;
    }

    /**
     * 获取 多语言 商品参数
     *
     * @param int|null $langID
     * @return string
     */
    public function getGoodsLangParameter(?int $langID): string
    {
        /** @var GoodsDetail $goodsDetail */
        $goodsDetail = $this->getAttr(self::RELATION_GOODS_DETAIL);

        if (!$langID) {
            return (string)$goodsDetail->parameter;
        }

        $goodsLangs = $this->getGoodsLangByLangID($langID);

        return $goodsLangs && $goodsLangs->goods_parameter ? $goodsLangs->goods_parameter : (string)$goodsDetail->parameter;
    }

    /**
     * 是否 库存充足
     *
     * @param int $quantity
     * @return bool
     */
    public function isStockSufficient(int $quantity = 1): bool
    {
        $quantity = max($quantity, 1);
        return $this->getAttr('total') > $quantity;
    }

    /**
     * 获取 ...$specItemIDs 规格项列表
     *
     * @param int ...$specItemIDs
     * @return GoodsSpecItem[]
     */
    public function getGoodsSpecItemsBySpecItemIDs(int ...$specItemIDs): array
    {
        return array_reduce(
            $this->getGoodsSpecs(),
            function (array $carry, GoodsSpec $spec) use ($specItemIDs) {
                return array_merge($carry, $spec->getSpecItemsByItemIDs(...$specItemIDs));
            },
            []
        );
    }

    /**
     * 获取 商品项缩略图
     *
     * @param int $optionID
     * @return string
     */
    public function getGoodsOptionThumbURL(int $optionID): string
    {
        // 获取商品项
        $goodsOption = $this->getGoodsOptionByOptionID($optionID);
        if (!$goodsOption) {
            return '';
        }

        // 获取规格列表
        $specs = $this->getGoodsSpecs();
        foreach ($goodsOption->getSpecItemIDs() as $specItemID) {
            foreach ($specs as $spec) {
                // 获取到一个就返回，一个 商品项 只有一个主图
                $specItem = $spec->getSpecItemByItemID($specItemID);
                if ($specItem && $specItem->thumb) {
                    return $specItem->thumb;
                }
            }
        }

        return '';
    }

    /**
     * 获取 类型1：自营  2：商家 3、供货商
     *
     * @return int
     */
    public function getGoodsSource(): int
    {
        return (int)$this->getAttr('leixing');
    }

    /**
     * 获取 商品图标IDs
     *
     * @return int[]
     */
    public function getIconIDs(): array
    {
        return self::iconIDStrToIDs((string)$this->getAttr('icon_id'));
    }

    /**
     * 获取 多语言 商品名称
     *
     * @param int $langID
     * @return GoodsLangName|null
     */
    protected function getGoodsLangNameByLangID(int $langID): ?GoodsLangName
    {
        if (!isset($this->_goodsLangNamesIndices[self::GOODS_LANG_NAMES_INDEX_KEY_LANG_ID])) {
            $goodsLangNames = (array)$this->getAttr(self::RELATION_GOODS_LANG_NAMES);

            $this->_goodsLangNamesIndices[self::GOODS_LANG_NAMES_INDEX_KEY_LANG_ID] = array_combine(array_column($goodsLangNames, 'lang_id'), $goodsLangNames);
        }

        return $this->_goodsLangNamesIndices[self::GOODS_LANG_NAMES_INDEX_KEY_LANG_ID][$langID] ?? null;
    }

    /**
     * 按 $langID 获取多语言
     *
     * @param int $langID
     * @return GoodsLang|null
     */
    public function getGoodsLangByLangID(int $langID): ?GoodsLang
    {
        if (!isset($this->_goodsLangsIndices[self::GOODS_LANGS_INDEX_KEY_LANG_ID])) {
            $goodsLangs = $this->getGoodsLangs();

            $this->_goodsLangsIndices[self::GOODS_LANGS_INDEX_KEY_LANG_ID] = !empty($goodsLangs)
                ? array_combine(array_column($goodsLangs, 'lang_id'), $goodsLangs)
                : [];

            unset($goodsLangs);
        }

        return $this->_goodsLangsIndices[self::GOODS_LANGS_INDEX_KEY_LANG_ID][$langID] ?? null;
    }

    /**
     * 获取 多语言列表
     * @use static::goodsLangs()
     *
     * @return GoodsLang[]
     */
    protected function getGoodsLangs(): array
    {
        return (array)$this->getAttr(self::RELATION_GOODS_LANGS);
    }

    /**
     * 关联 多语言
     *
     * @return HasMany
     */
    public function goodsLangs(): HasMany
    {
        return $this->hasMany(GoodsLang::class, 'goods_id', 'id');
    }

    /**
     * 获取 规格列表
     * @use static::goodsSpecs()
     *
     * @return GoodsSpec[]
     */
    public function getGoodsSpecs(): array
    {
        return (array)$this->getAttr(self::RELATION_GOODS_SPECS);
    }

    /**
     * 关联 规格
     *
     * @return HasMany
     */
    public function goodsSpecs(): HasMany
    {
        return $this->hasMany(GoodsSpec::class, 'goods_id', 'id')
            ->order('sort', 'asc')
            ->order('id', 'asc');
    }

    /**
     * 获取 $specItemIDs(规格项) 商品项
     *
     * @param GoodsSpecAttr $goodsSpecAttr
     * @return GoodsOption|null
     */
    public function getGoodsOptionByGoodsSpecAttr(GoodsSpecAttr $goodsSpecAttr): ?GoodsOption
    {
        if (!isset($this->_goodsOptionsIndices[self::GOODS_OPTIONS_INDEX_KEY_SPEC_ITEMS])) {
            $goodsOptions = $this->getGoodsOptions();

            $this->_goodsOptionsIndices[self::GOODS_OPTIONS_INDEX_KEY_SPEC_ITEMS] = !empty($goodsOptions)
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

        return $this->_goodsOptionsIndices[self::GOODS_OPTIONS_INDEX_KEY_SPEC_ITEMS][$goodsSpecAttr->toString()] ?? null;
    }

    /**
     * 获取 $optionIDs 多个商品项
     *
     * @param int ...$optionIDs
     * @return array
     */
    public function getGoodsOptionsByOptionIDs(int ...$optionIDs): array
    {
        return array_reduce($optionIDs, function (array $carry, int $optionID) {
            $goodsOption = $this->getGoodsOptionByOptionID($optionID);
            if ($goodsOption) {
                $carry[] = $goodsOption;
            }

            return $carry;
        }, []);
    }

    /**
     * 获取 $optionID 商品项
     *
     * @param int $optionID
     * @return GoodsOption|null
     */
    public function getGoodsOptionByOptionID(int $optionID): ?GoodsOption
    {
        if (!isset($this->_goodsOptionsIndices[self::GOODS_OPTIONS_INDEX_KEY_ID])) {
            $goodsOptions = $this->getGoodsOptions();

            $this->_goodsOptionsIndices[self::GOODS_OPTIONS_INDEX_KEY_ID] = !empty($goodsOptions)
                ? array_combine(array_column($goodsOptions, 'id'), $goodsOptions)
                : [];

            unset($goodsOptions);
        }

        return $this->_goodsOptionsIndices[self::GOODS_OPTIONS_INDEX_KEY_ID][$optionID] ?? null;
    }

    /**
     * 获取 商品项列表
     * @use static::goodsOptions()
     *
     * @return GoodsOption[]
     */
    protected function getGoodsOptions(): array
    {
        return (array)$this->getAttr(self::RELATION_GOODS_OPTIONS);
    }

    /**
     * 关联 商品项
     *
     * @return HasMany
     */
    public function goodsOptions(): HasMany
    {
        return $this->hasMany(GoodsOption::class, 'goods_id', 'id')
            /** @use GoodsOption::scopeOrderBySort() */
            ->orderBySort();
    }

    /**
     * 将 商品iconID字符串 转换成 ID数组
     *
     * @param string $goodsAttr
     * @return int[]
     */
    protected static function iconIDStrToIDs(string $iconIDStr): array
    {
        if (empty($iconIDStr)) {
            return [];
        }

        return array_unique(array_filter(array_map('intval', explode(self::ICON_ID_SEPARATOR, $iconIDStr))));
    }

    /**
     * 商品属性 格式化
     *
     * @param string $iconIDStr
     * @return string
     */
    protected static function normalizeIconID(string $iconIDStr): string
    {
        if (empty($iconIDStr)) {
            return '';
        }

        return implode(
            self::ICON_ID_SEPARATOR,
            self::iconIDStrToIDs($iconIDStr)
        );
    }

    // /**
    //  * 减少 商品库存
    //  * @param int $id
    //  * @param int $quantity
    //  * @return void
    //  * @throws DataNotFoundException
    //  * @throws ModelNotFoundException
    //  * @throws DbException
    //  * @throws Exception
    //  */
    // public static function decrGoodsStock(int $id, int $quantity)
    // {
    //     if ($quantity < 1) {
    //         throw new \InvalidArgumentException('quantity must be greater than 0');
    //     }
    //
    //     $db = (new self)->db();
    //     $db->startTrans();
    //     try {
    //         /** @var static|null $goods */
    //         $goods = (new static)->where('id', $id)->lock(true)->find();
    //         if (!$goods) {
    //             throw new \InvalidArgumentException('goods not exist');
    //         }
    //
    //         if (!$goods->isStockSufficient($quantity)) {
    //             throw new \InvalidArgumentException('goods stock insufficient');
    //         }
    //
    //         $goods->setDec('total', $quantity);
    //         $db->commit();
    //     } catch (\Exception $e) {
    //         $db->rollback();
    //         throw $e;
    //     }
    // }
    //
}
