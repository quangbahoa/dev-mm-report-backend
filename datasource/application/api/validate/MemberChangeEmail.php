<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class MemberChangeEmail extends Validate
{
    protected $rule = [
        'email' => 'require|email',
        'email_code' => 'require',
    ];

    protected $message = [
        'email.require' => '邮箱不能为空',
        'email.email' => '邮箱格式错误',
        'email_code.require' => '邮箱验证码不能为空',
    ];
}