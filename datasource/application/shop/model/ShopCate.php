<?php

namespace app\shop\model;

use app\internal\model\traits\fetcher\IDFetcher;
use think\model\relation\HasOne;

/**
 * @property-read self|null $parent
 */
final class ShopCate extends \app\internal\model\ShopCate
{
    use IDFetcher;

    const RELATION_PARENT_CATEGORY = 'parent_category';

    /**
     * 是否可用
     * @return bool
     */
    public function isAvailable(): bool
    {
        if ($this->getAttr('is_show') === self::IS_SHOW_FALSE) {
            return false;
        }
        if ($this->getAttr('pid') === self::ROOT_ID) {
            return false;
        }

        // 获取上级分类
        /** @var self $parent */
        $parent = $this->getAttr(self::RELATION_PARENT_CATEGORY);
        if (!$parent) {
            return false;
        }

        return $parent->getAttr('is_show') && $parent->getAttr('pid') === self::ROOT_ID;
    }

    /**
     * 获取上级分类
     *
     * @return HasOne
     */
    public function parentCategory(): HasOne
    {
        return $this->hasOne(self::class, 'id', 'pid');
    }

    /**
     * 获取可用的店铺分类
     * 只有 二级 分类可以挂商品
     *
     * @param int $shopId
     * @return self[]
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function fetchAvailableListByShopID(int $shopId): array
    {
        // 获取一级节点
        /** @var self[] $firstNodes */
        $firstNodes = (new ShopCate)
            ->whereByShow()
            ->where('shop_id', $shopId)
            ->where('pid', self::ROOT_ID)
            ->sortByDefault()
            ->select();

        // 获取二级节点
        /** @var self[] $secondNodes */
        $secondNodes = (new ShopCate)
            ->whereByShow()
            ->where('shop_id', $shopId)
            ->where('pid', 'in', array_map(fn(self $node) => $node->getAttr('id'), $firstNodes))
            ->sortByDefault()
            ->select();

        return array_reduce($firstNodes, (function () use ($secondNodes) {
            $pIdGroup = array_reduce($secondNodes, function (array $carry, self $secondNode) {
                $carry[$secondNode->pid][] = $secondNode;
                return $carry;
            }, []);

            return function (array $carry, self $firstNode) use ($pIdGroup) {
                if (isset($pIdGroup[$firstNode->id]) && !empty($pIdGroup[$firstNode->id])) {
                    array_walk($pIdGroup[$firstNode->id], function (self $secondNode) use ($firstNode) {
                        // 设置上级分类
                        $secondNode->setAttr(self::RELATION_PARENT_CATEGORY, $firstNode);
                    });

                    $carry = [...$carry, $firstNode, ...$pIdGroup[$firstNode->id]];
                }
                return $carry;
            };
        })(), []);
    }
}