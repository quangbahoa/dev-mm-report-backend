<?php
declare(strict_types=1);

namespace app\supplierapi\validate;

use think\Validate;

class UserChange extends Validate
{
    protected $rule = [
        'type'  => ['require', 'in:1,2,3'],
        'email' => ['requireIf:type,3', 'email'],
        'password' => ['requireIf:type,1', 'requireIf:type,2'],
        'pass_word' => ['requireWith:password', 'confirm:password']

    ];

    protected $message = [
        'type.require'    => '缺少参数',
        'type.in'         => '缺少参数',
        'email.requireIf' => '邮箱不能为空',
        'email.email'     => '邮箱格式错误',
        'password.requireIf' => '密码不能为空',
        'pass_word.requireWith' => '确认密码不能为空',
        'pass_word.confirm' => '重复密码不一致',
    ];
}