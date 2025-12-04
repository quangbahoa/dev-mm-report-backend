<?php

namespace app\common\validate;

use think\Validate;

class EmailCode extends Validate
{
    protected $rule = [
        'email'    => 'require|email',
        'sms_code' => 'require|length:6|regex:/^\d{6}$/',
        'type' => 'require|in:1,2,3,4,5,6,7,8,9,10,11,12,13'
    ];

    protected $message = [
        'sms_code.require' => '验证码不能为空',
        'sms_code.regex'   => '验证码为6位数字',
        'sms_code.length'  => '验证码错误',
        'type.require'     => '验证码类型不能为空',
        'type.in'          => '验证码类型参数错误',
        'email.email'      => '邮箱格式错误',
        'email.require'    => '邮箱不能为空',
    ];

    protected $scene = [
        'send'  => ['email', 'type'],
        'check' => ['email', 'sms_code', 'type']
    ];

}
