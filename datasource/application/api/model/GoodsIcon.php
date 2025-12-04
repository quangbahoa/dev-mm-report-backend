<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\traits\fetcher\IDFetcher;
use think\db\Query;

/**
 * 产品icon图标
 *
 * @property int $id id
 *
 * @method static Query|static byStatusEnabled(bool $enabled = true) 是否可用 查询范围
 * @use static::scopeByStatusEnabled()
 */
final class GoodsIcon extends \app\internal\model\GoodsIcon
{
    /** @use IDFetcher<GoodsIcon>  */
    use IDFetcher;

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query) {
        (new parent)->scopeByStatusEnabled($query);
    }
}