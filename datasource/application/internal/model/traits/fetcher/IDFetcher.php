<?php
declare(strict_types=1);

namespace app\internal\model\traits\fetcher;

use think\exception\DbException;

trait IDFetcher
{

    /**
     * 根据 ID 获取 信息
     *
     * @param int $id
     * @return static|null
     * @throws DbException
     */
    public static function fetchByID(int $id): ?self
    {
        return (new static())->find($id);
    }

    /**
     * @param int ...$ids
     * @return static[]
     * @throws DbException
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public static function fetchListByIDs(int ...$ids): array
    {
        $ids = array_unique($ids);
        if (empty($ids)) {
            return [];
        }

        return (array)(new self)
            ->where('id', 'in', $ids)
            ->select();
    }

    /**
     * 创建按ID获取模型 获取器
     *
     * @param int ...$ids
     * @return Fetcher<static>
     */
    public static function createIDFetcher(int ...$ids): Fetcher
    {
        return new Fetcher(new static(), ...$ids);
    }
}
