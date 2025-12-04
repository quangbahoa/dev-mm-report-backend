<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\traits\fetcher\IDFetcher;
use think\db\Query;

/**
 * 店铺标签
 * @property int $id ID
 */
final class ShopTag extends \app\internal\model\ShopTag
{
    /** @use IDFetcher */
    use IDFetcher;

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query)
    {
        $query->where('status', self::STATUS_ENABLED);
    }

    /**
     * 根据ID获取图标URL
     *
     * @param int $getTagID
     * @return string
     */
    public static function fetchTagIconURLByID(int $getTagID): string
    {
        return self::where('id', $getTagID)->value('img') ?: '';
    }
}
