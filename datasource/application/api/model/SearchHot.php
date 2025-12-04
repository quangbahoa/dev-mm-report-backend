<?php
declare(strict_types=1);

namespace app\api\model;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\exception\DbException;

class SearchHot extends \app\internal\model\SearchHot
{
    /**
     * 全局查询范围
     *
     * @param Query $query
     */
    protected static function base(Query $query): void
    {
        $query->where('not_display', self::NOT_DISPLAY_FALSE);
    }

    /**
     * 获取热门搜索列表
     * @param int $rows
     * @return self[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchHotList(int $rows = 10): array
    {
        return (new SearchHot)
            ->order('sort', 'desc')
            ->order('id', 'desc')
            ->limit($rows)
            ->with(self::RELATION_SEARCH_HOT_LANGS)
            ->select();
    }
}