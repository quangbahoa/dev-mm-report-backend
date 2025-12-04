<?php
declare(strict_types=1);

namespace app\shop\validate;

use think\Validate;

class ShopAdminPWD extends Validate
{
    protected $rule = [
        'phonecode'        => 'require',
        'password'         => 'require',
        'confirm_password' => ['requireWith:password', 'confirm:password'],
    ];

    protected $message = [
        'phonecode.require'            => '验证码不能为空',
        'password.require'             => '密码不能为空',
        'confirm_password.requireWith' => '确认密码不能为空',
        'confirm_password.confirm'     => '重复密码不一致',
    ];
}