<?php
declare(strict_types=1);

namespace app\api\model;

use think\exception\DbException;
use think\exception\PDOException;
use think\Model;

/**
 * 浏览记录模型
 *
 * @property int $id ID
 * @property int $shop_id 店铺ID
 * @property int $user_id 用户ID
 *
 * @package app\api\model
 */
class BrowseRecords extends Model
{
    const DATA_FORMAT = 'Y-m-d';

    // 只读字段
    protected $readonly = ['id', 'shop_id', 'user_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'shop_id' => 'integer',
        'user_id' => 'integer',
        'date'    => 'datetime:' . self::DATA_FORMAT,
        'time'    => 'integer'
    ];

    /**
     * 设置 浏览时间
     *
     * @param \DateTimeImmutable|null $currentDate
     * @return void
     */
    public function setBrowseAt(?\DateTimeImmutable $currentDate = null): void
    {
        $currentDate = $currentDate ?? new \DateTimeImmutable();

        $this->setAttr('date', $currentDate->format(self::DATA_FORMAT));
        $this->setAttr('time', $currentDate->getTimestamp());
    }

    /**
     * 设置时间戳
     *
     * @return int
     */
    protected function setTimeAttr(): int
    {
        return time();
    }

    /**
     * 添加 浏览记录
     * @param int $shopID
     * @param int $userID
     * @param \DateTimeImmutable|null $currentDate
     * @return void
     * @throws DbException
     * @throws PDOException
     */
    public static function addRecord(int $shopID, int $userID, ?\DateTimeImmutable $currentDate = null): void
    {
        $currentDate = $currentDate ?? new \DateTimeImmutable();

        self::startTrans();
        try {
            $record = self::get(['shop_id' => $shopID, 'user_id' => $userID, 'date' => $currentDate->format(self::DATA_FORMAT)]);
            if (!$record) {
                $record = new self([
                    'shop_id' => $shopID,
                    'user_id' => $userID
                ]);
                $record->setBrowseAt($currentDate);
                $record->save();
            }
            self::commit();
        } catch (\Exception $e) {
            self::rollback();
            throw $e;
        }
    }
}