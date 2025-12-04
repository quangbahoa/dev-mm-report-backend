<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\Query;
use think\Exception;
use think\exception\PDOException;
use think\Model;

/**
 * 用户收货地址 基础类
 *
 * @property-read int $id ID
 * @property-read int $user_id 用户 ID
 * @property-read int $is_default 是否默认地址:0:否;1:是;
 * @property-read string $contacts 收货人姓名
 * @property-read string $phone 联系手机
 * @property-read int $cty_id 国家 ID
 * @property-read string $country 国家名称
 * @property-read int $pro_id 省份 ID
 * @property-read string $province 省份名称
 * @property-read int $city_id 城市 ID
 * @property-read string $city 城市名称
 * @property-read int $area_id 区域 ID
 * @property-read string $area 区域名称
 * @property-read string $datavalue 省份城市区域编号组合
 * @property-read string $address 详细地址
 * @property-read string $code 手机区号
 * @property-read int $addtime 添加时间
 *
 * @method Query|static byDefault() 默认地址 查询范围
 * @see static::scopebyDefault()
 */
class Address extends Model
{
    const IS_DEFAULT_FALSE = 0;
    const IS_DEFAULT_TRUE  = 1;

    // 只读字段
    protected $readonly = ['id', 'user_id'];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;

    // 创建时间字段
    protected $createTime = 'addtime';

    // 更新时间字段
    protected $updateTime = false;

    // 字段类型或者格式转换
    protected $type = [
        'id'         => 'integer',
        'user_id'    => 'integer', // 用户 ID
        'is_default' => 'integer', // 是否默认地址:0:否;1:是;
        'contacts'   => 'string',  // 收货人姓名
        'phone'      => 'string',  // 联系手机
        'cty_id'     => 'integer', // 国家 ID
        'country'    => 'string',  // 国家名称
        'pro_id'     => 'integer', // 省份 ID
        'province'   => 'string',  // 省份名称
        'city_id'    => 'integer', // 城市 ID
        'city'       => 'string',  // 城市名称
        'area_id'    => 'integer', // 区域 ID
        'area'       => 'string',  // 区域名称
        'datavalue'  => 'string',  // 省份城市区域编号组合
        'address'    => 'string',  // 详细地址
        'code'       => 'string',  // 手机区号
        'addtime'    => 'integer', // 添加时间
    ];

    /**
     * 设置用户默认地址
     * @throws PDOException
     * @throws Exception
     */
    public static function setUserDefaultAddress(int $userID, int $addressID): void
    {
        $db = (new static)->db();
        $db->startTrans();
        try {
            $db->where('user_id', $userID)->update(['is_default' => self::IS_DEFAULT_FALSE]);
            $db->where('id', $addressID)->update(['is_default' => self::IS_DEFAULT_TRUE]);
            $db->commit();
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    public function isDefault(): bool
    {
        return $this->getAttr('is_default') === self::IS_DEFAULT_TRUE;
    }

    /**
     * 默认地址 查询范围
     *
     * @return void
     */
    public function scopeByDefault(): void
    {
        $this->where('is_default', self::IS_DEFAULT_TRUE);
    }
}