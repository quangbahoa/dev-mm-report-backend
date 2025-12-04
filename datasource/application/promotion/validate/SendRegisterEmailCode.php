<?php
declare(strict_types=1);

namespace app\promotion\validate;

use think\Validate;

class SendRegisterEmailCode extends Validate
{
    protected $rule = [
        'email' => 'require|email',
    ];

    protected $message = [
        'email.require' => '邮箱不能为空',
        'email.email'   => '邮箱格式错误',
    ];
}