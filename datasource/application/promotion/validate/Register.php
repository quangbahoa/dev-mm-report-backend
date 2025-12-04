<?php
declare(strict_types=1);

namespace app\promotion\validate;

use think\Validate;

class Register extends Validate
{
    protected $rule = [
        'email'            => 'require|email',
        'email_code'       => 'require',
        'password'         => 'require',
        'password_confirm' => 'requireWith:password|confirm:password',
    ];

    protected $message = [
        'email.require'                => '邮箱不能为空',
        'email.email'                  => '邮箱格式错误',
        'email_code.require'           => '邮箱验证码不能为空',
        'password.require'             => '密码不能为空',
        'password_confirm.requireWith' => '确认密码不能为空',
        'password_confirm.confirm'     => '确认密码不正确',
    ];
}