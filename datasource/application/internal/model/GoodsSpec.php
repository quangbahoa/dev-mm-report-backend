<?php

namespace app\internal\model;

use think\db\Query;
use think\Model;
use think\model\relation\HasMany;

/**
 * 商品规格 基础类
 *
 * @property-read int $id
 * @property-read int $goods_id 商品id
 * @property-read string $title 规格标题
 * @property-read int $sort 排序 升序 小的排序值靠前
 *
 * @property-read GoodsSpecItem[] $goods_spec_items 商品规格项
 */
class GoodsSpec extends Model
{
    const RELATION_GOODS_SPEC_ITEMS = 'goods_spec_items';

    // 只读字段
    protected $readonly = ['id', 'goods_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'       => 'integer',
        'goods_id' => 'integer', // 商品id
        'title'    => 'string',  // 规格标题
        'sort'     => 'integer'  // 排序 升序 小的排序值靠前
    ];

    const SPEC_ITEMS_INDEX_KEY_ID = 'id';
    /**
     * @var array<string, array<scalar, static>>
     */
    protected array $_specItemsIndices;

    /**
     * 全局查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $query->with([self::RELATION_GOODS_SPEC_ITEMS]);
    }

    /**
     * 根据 ...$specItemIDs 获取多个规格项
     *
     * @param int ...$specItemIDs
     * @return array
     */
    public function getSpecItemsByItemIDs(int ...$specItemIDs): array
    {
        return array_reduce($specItemIDs, function (array $carry, int $specItemID) {
            $specItem = $this->getSpecItemByItemID($specItemID);
            if ($specItem) {
                $carry[] = $specItem;
            }

            return $carry;
        }, []);
    }

    /**
     * 根据 $itemID 获取规格项
     *
     * @param int $itemID
     * @return GoodsSpecItem|null
     */
    public function getSpecItemByItemID(int $itemID): ?GoodsSpecItem
    {
        if (!isset($this->_specItemsIndices[self::SPEC_ITEMS_INDEX_KEY_ID])) {
            $specItems = $this->getAttr(self::RELATION_GOODS_SPEC_ITEMS);

            $this->_specItemsIndices[self::SPEC_ITEMS_INDEX_KEY_ID] = !empty($specItems)
                ? array_combine(array_column($specItems, self::SPEC_ITEMS_INDEX_KEY_ID), $specItems)
                : [];

            unset($specItems);
        }

        return $this->_specItemsIndices[self::SPEC_ITEMS_INDEX_KEY_ID][$itemID] ?: null;
    }

    /**
     * 获取 规格项
     * @use static::goodsSpecItems()
     *
     * @return GoodsSpecItem[]
     */
    public function getSpecItems(): array
    {
        return (array)$this->getAttr('goods_spec_items');
    }

    /**
     * 关联 商品规格项
     *
     * @return HasMany
     */
    public function goodsSpecItems(): HasMany
    {
        return $this->hasMany(GoodsSpecItem::class, 'spec_id', 'id')
            ->order('sort', 'asc')
            ->order('id', 'asc');
    }
}
