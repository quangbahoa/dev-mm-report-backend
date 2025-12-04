<?php
declare(strict_types=1);

namespace app\shop\model;

use app\internal\model\traits\ModelName;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\exception\DbException;
use think\model\relation\BelongsTo;

/**
 * @property-read Category $category
 */
final class ManageCate extends \app\internal\model\ManageCate
{
    use ModelName;

    const RELATION_CATEGORY = 'category';

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $alias = self::modelName();
        $query->alias($alias)
            ->whereExists(
                (new Category())->fetchSql()->whereExp('id', "= `{$alias}`.`cate_id`")->column(1)
        );
        unset($alias);

        $query->with(self::RELATION_CATEGORY);
    }

    /**
     * 关联经营类目
     *
     * @return BelongsTo
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'cate_id', 'id');
    }

    /**
     * 根据店铺ID获取审核通过的经营类目
     *
     * @param int $shopId
     * @return self[]
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function fetchCheckedPassedListByShopId(int $shopId): array
    {
        return (new self)
            ->where('shop_id', $shopId)
            ->whereByCheckedPassed()
            ->select();
    }
}