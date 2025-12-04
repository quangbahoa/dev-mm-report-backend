<?php
declare(strict_types=1);

namespace app\shopapi\validate;

use think\Validate;

class ShopsPassword extends Validate
{
    protected $rule = [
        'type'     => ['require', 'in:1,2'],
        'password' => 'require',
        'pwd'      => ['requireIf:type,1', 'confirm:password'],
    ];

    protected $message = [
        'type.require'     => '参数错误',
        'type.in'          => '参数错误',
        'password.require' => '密码不能为空',
        'pwd.requireIf'    => '确认密码不能为空',
        'pwd.confirm'      => '重复密码不一致',
    ];
}