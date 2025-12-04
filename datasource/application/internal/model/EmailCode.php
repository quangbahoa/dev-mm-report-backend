<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 邮箱验证码 基础模型
 * @property-read int $id
 * @property-read string $email 邮箱
 * @property-read string $sms_code
 * @property-read int $create_time
 * @property-read int $type
 * @property-read string $ip
 */
class EmailCode extends Model
{
    const TYPE_REGISTER                    = 1; // 注册
    const TYPE_FORGET_PASSWORD             = 3; // 找回密码
    const TYPE_SET_AND_CHANGE_PAY_PASSWORD = 5; // 设置、修改支付密码

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'          => 'integer',
        'email'       => 'string',  // 邮箱
        'sms_code'    => 'string',  // 验证码
        'create_time' => 'integer', // 发送时间
        'type'        => 'integer', // 验证码类型：7:商家入驻申请;8:商家修改邮箱;9:采购平台邮箱注册;10:采购平台找回密码
        'ip'          => 'string',  // 用户ip
    ];

    /**
     * 获取 验证码
     * @return string
     */
    public function getVerifyCode(): string
    {
        return (string)$this->getAttr('sms_code');
    }

    /**
     * 验证 验证码
     *
     * @param string $verifyCode
     * @return bool
     */
    public function checkVerifyCode(string $verifyCode): bool
    {
        return $this->getVerifyCode() === $verifyCode;
    }

    /**
     * 获取 发送时间
     *
     * @return int
     */
    public function getCreateTime(): int
    {
        return (int)$this->getAttr('create_time');
    }
}
