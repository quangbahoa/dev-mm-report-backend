<?php
declare(strict_types=1);

namespace app\shopapi\validate;

use think\Validate;

class LoginRegister extends Validate
{
    protected $rule = [
        'country_code' => 'require',
        'phone'        => 'require',
        'code'         => ['require', 'length' => 6],
        'password'     => 'require',
        'pwd'          => ['requireWith:password', 'confirm:password'],
    ];

    protected $message = [
        'country_code'     => '参数错误',
        'phone.require'    => '手机号不能为空',
        'code.require'     => '验证码不能为空',
        'password.require' => '密码不能为空',
        'pwd.requireWith'  => '确认密码不能为空',
        'pwd.confirm'      => '重复密码不一致',
    ];
}