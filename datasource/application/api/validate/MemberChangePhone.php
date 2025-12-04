<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class MemberChangePhone extends Validate
{
    protected $rule = [
        'country_code' => 'number',
        'phone'        => 'require|number',
        'code'         => 'require|number|length:6',
    ];

    protected $message = [
        'country_code.number' => '国家代码参数错误',
        'phone.require'       => '手机号不能为空',
        'phone.number'        => '手机号码格式不正确',
        'code.require'        => '验证码不能为空',
        'code.number'         => '验证码格式不正确',
        'code.length'         => '验证码格式不正确',
    ];
}