<?php
declare(strict_types=1);

namespace app\api\model;

use think\db\Query;

class PayType extends \app\internal\model\PayType
{
    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $query->where('is_open', self::IS_OPEN_FALSE);
    }

    /**
     * 获取支付类型列表
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function fetchList(): array
    {
        return (new self)
            ->order('sort', 'asc')
            ->select();
    }
}