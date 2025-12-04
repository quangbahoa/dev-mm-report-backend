<?php
declare(strict_types=1);

namespace app\shop\model;

use app\internal\model\ManageCate;
use app\internal\model\traits\ModelName;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\exception\DbException;

final class Category extends \app\internal\model\Category
{
    use ModelName;

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $query->where('is_show', self::IS_SHOW_TRUE);
    }

    /**
     * 根据ID获取分类
     *
     * @param int $id
     * @return self|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchByID(int $id): ?self
    {
        return self::categoryIDIndex()[$id] ?? null;
    }

    /**
     * 获取店铺分类列表
     *
     * @param int $shopId
     * @return array
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function fetchListByShopId(int $shopId): array
    {
        $categoryIDs = (new ManageCate())
            ->where('shop_id', $shopId)
            ->whereByCheckedPassed()
            ->column('cate_id');

        if (empty($categoryIDs)) {
            return [];
        }

        // 获取一级分类
        $categories = array_reduce($categoryIDs, function (array $carry, int $categoryID) {
            if (isset(self::categoryIDIndex()[$categoryID])) {
                $carry[] = self::categoryIDIndex()[$categoryID];
            }
            return $carry;
        }, []);

        if (empty($categories)) {
            return [];
        }

        return array_reduce($categories, function (array $carry, self $category) {
            // 店铺只能申请一级分类
            if ($category->pid !== self::ROOT_ID) {
                return $carry;
            }

            // 获取二级分类
            $secondCategories = self::categoryPIDIndex()[$category->id];
            if (empty($secondCategories)) {
                return $carry;
            }

            $data = [];
            foreach ($secondCategories as $secondCategory) {
                // 获取三级分类
                $threeCategories = self::categoryPIDIndex()[$secondCategory->id];
                if (!empty($threeCategories)) {
                    $data = [...$data, ...[$secondCategory, ...$threeCategories]];
                }
            }
            if (empty($data)) {
                return $carry;
            }

            return [...$carry, ...[$category, ...$data]];
        }, []);
    }


    /**
     * 判断分类是否可以添加商品
     * 只有 三级分类可以添加商品
     *
     * @return bool
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function canAddGoods(): bool
    {
        if ($this->getAttr('pid') === self::ROOT_ID) {
            return false;
        }

        if (!self::categoryIDIndex()[$this->getAttr('pid')]) {
            return false;
        }

        $secondCategory = self::categoryIDIndex()[$this->getAttr('pid')];
        if ($secondCategory->getAttr('pid') === self::ROOT_ID) {
            return false;
        }

        $firstCategory = self::categoryIDIndex()[$secondCategory->getAttr('pid')];
        return $firstCategory->getAttr('pid') === self::ROOT_ID;
    }

    /**
     * 获取PID 分组
     *
     * @return array<int, self[]>
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private static function categoryPIDIndex(): array
    {
        static $pidIndex = null;
        if ($pidIndex === null) {
            $pidIndex = array_reduce(self::categoryIDIndex(), function (array $carry, self $category) {
                $carry[$category->getAttr('pid')][] = $category;
                return $carry;
            }, []);
        }

        return $pidIndex;
    }

    /**
     * 获取所有分类
     *
     * @return array<int, self>
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private static function categoryIDIndex(): array
    {
        static $idIndex = null;
        if ($idIndex === null) {
            // 获取一级分类
            $firstNodes = (array)(new self)
                ->where('pid', self::ROOT_ID)
                ->sortByDefault()
                ->select();
            if (empty($firstNodes)) {
                $idIndex = [];
                return $idIndex;
            }

            // 获取二级分类
            $secondNodes = (array)(new self)
                ->where('pid', 'in', array_column($firstNodes, 'id'))
                ->sortByDefault()
                ->select();
            if (empty($secondNodes)) {
                $idIndex = [];
                return $idIndex;
            }

            // 获取三级分类
            $thirdNodes = (array)(new self)
                ->where('pid', 'in', array_column($secondNodes, 'id'))
                ->sortByDefault()
                ->select();
            if (empty($thirdNodes)) {
                $idIndex = [];
                return $idIndex;
            }

            $categories = array_reduce($firstNodes, (function () use ($secondNodes, $thirdNodes) {
                $secondNodesPIDGroup = array_reduce($secondNodes, function (array $carry, self $secondNode) {
                    $carry[$secondNode->getAttr('pid')][] = $secondNode;
                    return $carry;
                }, []);

                $thirdNodesPIDGroup = array_reduce($thirdNodes, function (array $carry, self $thirdNode) {
                    $carry[$thirdNode->getAttr('pid')][] = $thirdNode;
                    return $carry;
                }, []);

                return function (array $carry, self $firstNode) use ($secondNodesPIDGroup, $thirdNodesPIDGroup) {
                    if (!isset($secondNodesPIDGroup[$firstNode['id']])) {
                        return $carry;
                    }

                    $children = array_reduce(
                        $secondNodesPIDGroup[$firstNode['id']],
                        function (array $carry, self $secondNode) use ($thirdNodesPIDGroup) {
                            if (isset($thirdNodesPIDGroup[$secondNode->getAttr('id')])) {
                                $carry = [...$carry, ...[$secondNode, ...$thirdNodesPIDGroup[$secondNode->getAttr('id')]]];
                            }

                            return $carry;
                        },
                        []
                    );

                    if (!empty($children)) {
                        $carry = [...$carry, ...[$firstNode, ...$children]];
                    }
                    return $carry;
                };
            })(), []);
            if (empty($categories)) {
                $idIndex = [];
                return $idIndex;
            }
            $idIndex = array_combine(array_column($categories, 'id'), load_relation($categories, self::RELATION_CATEGORY_LANGS));
        }

        return $idIndex;
    }
}
