<?php
declare(strict_types=1);

namespace app\api\model;


use think\db\Query;

class Thcate extends \app\internal\model\Thcate
{
    /**
     * 全局查询范围
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query) {
        $query->where('is_show', self::IS_SHOW_TRUE);
    }

    /**
     * 获取待发货的分类
     * @return self[]
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function fetchListByWaitShipping(): array
    {
        $cate =  (new self)
            ->where('id', self::CATE_REFUND_ONLY_ID)
            ->find();

        return $cate ? [$cate] : [];
    }

    /**
     * 获取已发货的分类
     * @return self[]
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function fetchListByShipped(): array
    {
        $cate =  (new self)
            ->order('sort', 'asc')
            ->select();

        return $cate;
    }
}