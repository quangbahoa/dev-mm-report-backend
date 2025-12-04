<?php
declare(strict_types=1);

namespace app\shop\validate;

use think\Validate;

class ShopAdminEmail extends Validate
{
    protected $rule = [
        'email'     => ['require', 'email'],
        'code'      => 'require',
        'email_code' => 'require',
    ];

    protected $message = [
        'email.require'     => '邮箱不能为空',
        'email.email'       => '请填写正确的邮箱',
        'code.require'      => '请填写邮箱验证码',
        'email_code.require' => '请填写邮箱验证码',
    ];
}