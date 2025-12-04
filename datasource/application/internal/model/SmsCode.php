<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\NewModelQuery;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Model;

/**
 * 短信验证码 基础模型类
 * @property-read int $id
 * @property-read string $phone
 * @property-read string $sms_code
 * @property-read int $create_time
 * @property-read int $type 验证码类型：1:注册,2:短信快捷登录,3:找回密码,修改密码,4:绑定子账号,5:设置、修改支付密码,6:修改手机号,7:商家入驻申请,8:商家入驻订单,9:商品下单,10:个人中心手机号认证(COD用)
 *  21:买家注册，22:买家短信快捷登录
 * @property-read string $ip
 * @property-read int $is_use 1已使用 2未使用
 */
class SmsCode extends Model
{
    use NewModelQuery;

    const TYPE_REGISTER                   = 1;  // 注册
    const TYPE_SMS_LOGIN                  = 2;  // 短信快捷登录
    const TYPE_FORGET_AND_SET_PASSWORD    = 3;  // 找回密码,修改密码
    const TYPE_BIND_SUB_ACCOUNT           = 4;  // 绑定子账号
    const TYPE_SET_PAY_PASSWORD           = 5;  // 设置、修改支付密码
    const TYPE_CHANGE_PHONE               = 6;  // 修改手机号
    const TYPE_SHOP_APPLY                 = 7;  // 商家入驻申请
    const TYPE_SHOP_ORDER                 = 8;  // 商家入驻订单
    const TYPE_GOODS_ORDER                = 9;  // 商品下单
    const TYPE_PERSONAL_CENTER_PHONE_AUTH = 10; // 个人中心手机号认证(COD用)

    const TYPE_MEMBER_REGISTER                = 21;  // 买家注册
    const TYPE_MEMBER_SMS_LOGIN               = 22;  // 买家短信快捷登录
    const TYPE_MEMBER_FORGET_AND_SET_PASSWORD = 23;  // 找回密码,修改密码
    const TYPE_MEMBER_CHANGE_EMAIL            = 24;  // 修改邮箱
    const TYPE_MEMBER_SET_PAY_PASSWORD        = 25;  // 设置、修改支付密码
    const TYPE_MEMBER_CHANGE_PHONE            = 26;  // 修改手机号
    const TYPE_MEMBER_CHANGE_PHONE_NEW_PHONE  = 28;  // 修改手机号新手机

    const IS_USE_USED   = 1; // 已使用
    const IS_USE_UNUSED = 2; // 未使用

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'          => 'integer',
        'phone'       => 'string',
        'sms_code'    => 'string',
        'create_time' => 'integer',
        'type'        => 'integer',
        'ip'          => 'string',
        'is_use'      => 'integer',
    ];

    /**
     * 获取手机号今日发送次数
     * @param string $phone
     * @return int
     * @throws \think\Exception
     */
    public static function fetchTodayCountByPhone(string $phone): int
    {
        $todayStart = (new \DateTimeImmutable())->setTime(0, 0);
        return (new self)
            ->where('phone', $phone)
            ->where('create_time', '>=', $todayStart->getTimestamp())
            ->count();
    }

    /**
     * 标记验证码已使用
     * @param string $phone
     * @param string $code
     * @return void
     */
    public static function markSmsCodeAsUsed(string $phone, string $code): void
    {
        (new self)->where('phone', $phone)
            ->where('sms_code', $code)
            ->where('is_use', self::IS_USE_UNUSED)
            ->order('id', 'asc')
            ->limit(1)
            ->update([
                'is_use' => self::IS_USE_USED,
            ]);
    }

    /**
     * 获取手机号最后一次发送的验证码
     * @param string $number
     * @param int $type
     * @return SmsCode|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchLastByPhone(string $number, int $type): ?self
    {
        return (new self)
            ->where('phone', $number)
            ->where('type', $type)
            ->order('id', 'DESC')
            ->find();
    }

    /**
     * 检查验证码是否正确
     *
     * @param string $code
     * @return bool
     */
    public function checkCode(string $code): bool
    {
        if ($this->getAttr('is_use') === self::IS_USE_USED) {
            return false;
        }

        if ($this->getAttr('sms_code') !== $code) {
            return false;
        }

        return true;
    }

    /**
     * 是否过期
     * @param int $validDurationSeconds
     * @return bool
     */
    public function isExpired(int $validDurationSeconds): bool
    {
        return time() - $this->getAttr('create_time') > $validDurationSeconds;
    }
}
