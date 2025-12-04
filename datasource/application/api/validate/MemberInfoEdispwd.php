<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class MemberInfoEdispwd extends Validate
{
    protected $rule = [
        'pwd' => 'require',
        'repeatPwd' => 'requireWith:pwd|confirm:pwd',
        'email' => 'email',
        'phone' => 'number',
        'code'  => 'number|length:6',
    ];

    protected $message = [
        'pwd.require' => '密码不能为空',
        'repeatPwd.requireWith' => '确认密码不能为空',
        'repeatPwd.confirm' => '两次密码不一致',
        'email.email' => '邮箱格式不正确',
        'phone.number' => '手机号码格式不正确',
        'code.number' => '验证码格式不正确',
        'code.length' => '验证码格式不正确',
    ];
}
