<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\tree\Tree;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\exception\DbException;

/**
 * 店铺分类
 */
class ShopCate extends \app\internal\model\ShopCate
{
    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $query->where('is_show', self::IS_SHOW_TURE);
    }

    /**
     * 是否有父级分类
     *
     * @return bool
     */
    public function hasParent(): bool
    {
        return $this->pid !== self::ROOT_ID;
    }

    /**
     * 获取店铺分类树
     *
     * @param int $shopID
     * @return Tree|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchTreeByShopID(int $shopID): ?Tree
    {
        $categories = self::fetchListByShop($shopID);

        if (empty($categories)) {
            return null;
        }

        // 生成树形结构
        return new Tree(
            $categories,
            fn(self $category) => !$category->hasParent(),
            fn(self $category, self $parent) => $category->pid === $parent->id,
        );
    }
}