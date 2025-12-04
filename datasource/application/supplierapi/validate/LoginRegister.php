<?php
declare(strict_types=1);

namespace app\supplierapi\validate;

use think\Validate;

class LoginRegister extends Validate
{
    protected $rule = [
        'email'    => ['require', 'email'],
        'code'     => 'require',
        // 'country_code' => 'require',
        'password' => 'require',
    ];

    protected $message = [
        'email.require'    => '邮箱不能为空',
        'email.email'      => '邮箱格式错误',
        'code.require'     => '验证码不能为空',
        // 'country_code'     => '参数错误',
        'password.require' => '密码不能为空',
    ];
}