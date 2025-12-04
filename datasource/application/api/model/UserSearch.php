<?php
declare(strict_types=1);

namespace app\api\model;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;

class UserSearch extends \app\internal\model\UserSearch
{
    /**
     * 添加搜索记录
     *
     * @param int $uid
     * @param string $keyword
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public static function addRecord(int $uid, string $keyword): void
    {
        $db = (new self)->db();
        $db->startTrans();
        try {
            $record = (new UserSearch)->where('uid', $uid)->where('keyword', $keyword)->lock(true)->find();
            if ($record) {
                $record->setInc('total');
            } else {
                self::create([
                    'uid'     => $uid,
                    'keyword' => $keyword,
                    'total'   => 1,
                ]);
            }
            $db->commit();
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * 获取用户搜索记录
     * @param int $uid
     * @param int $rows
     * @return self[]
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function fetchRecentListByUid(int $uid, int $rows = 10): array
    {
        return (new UserSearch)->where('uid', $uid)
            ->order('id', 'desc')
            ->limit($rows)
            ->select();
    }
}