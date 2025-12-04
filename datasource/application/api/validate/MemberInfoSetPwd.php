<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class MemberInfoSetPwd extends Validate
{
    // 当前验证的规则
    protected $rule = [
        'password' => 'require',
        'repwd' => 'requireWith:password|confirm:password',
    ];

    // 验证提示信息
    protected $message = [
        'password.require' => '密码不能为空',
        'repwd.requireWith' => '确认密码不能为空',
        'repwd.confirm' => '确认密码不正确',
    ];
}