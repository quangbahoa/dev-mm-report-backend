<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\traits\fetcher\IDFetcher;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;

/**
 * 用户收货地址
 */
class Address extends \app\internal\model\Address
{
    use IDFetcher;

    // 新增自动完成列表
    protected $insert = ['datavalue'];

    protected function setDatavalueAttr(?string $value, array $data): string
    {
        if ($value === null) {
            $value = implode(',', [$data['country'], $data['pro'], $data['city'], $data['area']]);
        }

        return $value;
    }

    /**
     * 根据用户ID获取收货地址列表
     * @param int $userID
     * @return self[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchListByUserID(int $userID): ?array {
        return static::where('user_id', $userID)
            ->order('is_default', 'desc')
            ->order('id', 'desc')
            ->select();
    }

    /**
     * 根据用户ID获取收货地址
     * @param int $userID
     * @param int $id
     * @param bool $useDefault 是否使用默认地址
     * @return static|null
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function fetchUserByID(int $userID, int $id, bool $useDefault = false): ?self
    {
        $address = static::where('user_id', $userID)
            ->where('id', $id)
            ->find();
        if ($address) {
            return $address;
        }

        if ($useDefault) {
            return static::where('user_id', $userID)
                ->where('is_default', 1)
                ->find();
        }

        return null;
    }

    public static function fetchUserDefault(int $userID): ?self
    {
        return static::where('user_id', $userID)
            ->where('is_default', 1)
            ->find();
    }
}