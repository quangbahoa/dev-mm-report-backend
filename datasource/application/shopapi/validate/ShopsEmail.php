<?php
declare(strict_types=1);

namespace app\shopapi\validate;

use think\Validate;

class ShopsEmail extends Validate
{
    protected $rule = [
        'email'     => 'require',
        'code'      => 'require',
    ];

    protected $message = [
        'email.require'     => '邮箱或验证码不能为空',
        'code.require'      => '邮箱或验证码不能为空',
    ];
}