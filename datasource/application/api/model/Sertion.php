<?php
declare(strict_types=1);

namespace app\api\model;

use think\db\Query;

/**
 * 服务配置
 */
class Sertion extends \app\internal\model\Sertion
{
    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query)
    {
        (new parent)->scopeByShow($query);
    }

    /**
     * 根据 IDs 获取服务名称
     *
     * @param int ...$ids
     * @return string[]
     */
    public static function getServerNamesByIDs(int ...$ids): array
    {
        return self::sortBySort()->whereIn('id', $ids)->column('ser_name');
    }
}
