<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\tree\Tree;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\exception\DbException;

/**
 * 分类模型
 *
 * @property int id ID
 * @property int pid 上级id
 *
 * @package app\api\model
 */
final class Category extends \app\internal\model\Category
{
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
     * 获取 分类树
     *
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     */
    public static function fetchTree(): ?Tree
    {
        $nodes = self::allCategories();
        if (empty($nodes)) {
            return null;
        }

        return new Tree(
            $nodes,
            fn(self $category) => $category->getAttr('pid') === self::ROOT_ID,
            fn(self $category, self $parent) => $category->getAttr('pid') === $parent->getAttr('id'),
        );
    }

    /**
     * 获取分类
     * @param int $categoryID
     * @return self|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchById(int $categoryID): ?self
    {
        $nodes = self::allCategories();
        if (empty($nodes)) {
            return null;
        }
        $nodeIDIndex = array_combine(array_column($nodes, 'id'), $nodes);

        return $nodeIDIndex[$categoryID] ?? null;
    }

    /**
     * 获取一级子分类
     *
     * @return Category[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchFirstChildren(): array
    {
        return array_values(array_filter(
            self::allCategories(), fn(self $category) => $category->getAttr('pid') === self::ROOT_ID
        ));

        // return (new Category)
        //     ->where('pid', self::ROOT_ID)
        //     ->order('sort', 'asc')
        //     ->select();
    }

    /**
     * 获取所有子分类
     * @param int $categoryID
     * @return array
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchAllChildren(int $categoryID):array
    {
        $nodes = self::allCategories();
        if (empty($nodes)) {
            return [];
        }
        $nodeIDIndex = array_combine(array_column($nodes, 'id'), $nodes);
        if (!isset($nodeIDIndex[$categoryID])) {
            return [];
        }

        $result = [];

        $parentIDs = [$nodeIDIndex[$categoryID]->getAttr('id')];

        while (true) {
            $children = array_filter($nodes, fn (self $node) => in_array($node->getAttr('pid'), $parentIDs));
            if (empty($children)) {
                break;
            }
            $result = array_merge($result, array_values($children));

            $parentIDs = array_column($children, 'id');
        }
        return $result;
    }

    /**
     * 获取推荐分类
     *
     * @return self[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchRecommends(int $rows = 10): array
    {
         $recommends = array_values(array_filter(
            self::allCategories(), fn(self $category) => $category->getAttr('show_in_recommend') === self::SHOW_IN_RECOMMEND_TRUE
        ));

        return array_slice($recommends, 0, $rows);

        // return (new Category)
        //     ->where('show_in_recommend', self::SHOW_IN_RECOMMEND_TRUE)
        //     ->order('sort', 'asc')
        //     ->sortByDefault()
        //     ->select();
    }

    /**
     * 获取所有分类
     * @return array
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function allCategories(): array {
        static $categories = null;
        if ($categories === null) {
            $firstNodes = (new self)
                ->where('pid', self::ROOT_ID)
                ->sortByDefault()
                ->select();
            if (!$firstNodes) {
                return [];
            }

            $secondNodes = (new self)
                ->whereIn('pid', array_column($firstNodes, 'id'))
                ->sortByDefault()
                ->select();
            if (!$secondNodes) {
                return [];
            }

            $threeNodes = (new self)
                ->whereIn('pid', array_column($secondNodes, 'id'))
                ->sortByDefault()
                ->select();
            if (!$threeNodes) {
                return [];
            }

            $secondNodes = array_filter((array)$secondNodes, (function () use ($threeNodes) {
                $threeNodeParentIds = array_unique(array_column($threeNodes, 'pid'));
                return fn(self $category) => in_array($category->getAttr('id'), $threeNodeParentIds);
            })());

            $firstNodes = array_filter((array)$firstNodes, (function () use ($secondNodes) {
                $secondNodeParentIds = array_unique(array_column($secondNodes, 'pid'));
                return fn(self $category) => in_array($category->getAttr('id'), $secondNodeParentIds);
            })());

            $categories = load_relation([...$firstNodes, ...$secondNodes, ...$threeNodes], self::RELATION_CATEGORY_LANGS);
        }
        return $categories;
    }
}
