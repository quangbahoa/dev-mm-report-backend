<?php
declare(strict_types=1);

namespace app\shop\validate;

use think\Validate;

class ShopAdminPayPWD extends Validate
{
    protected $rule = [
        'phonecode'   => 'require',
        'paypwd'      => 'require',
        'confirm_pwd' => ['requireWith:paypwd', 'confirm:paypwd'],
    ];

    protected $message = [
        'phonecode.require'       => '请填写手机验证码',
        'paypwd.require'          => '密码不能为空',
        'confirm_pwd.requireWith' => '确认密码不能为空',
        'confirm_pwd.confirm'     => '确认密码不正确',
    ];
}