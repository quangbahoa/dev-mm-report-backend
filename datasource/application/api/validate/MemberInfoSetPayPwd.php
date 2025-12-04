<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class MemberInfoSetPayPwd extends Validate
{
    // 当前验证的规则
    protected $rule = [
        'current' => 'in:0,1', // 0:手机验证 1:邮箱验证
        'email'   => 'requireIf:current,1|email',
        'phone'   => 'requireIf:current,0|/^0?([1-9]\d{8})$/',
        'code'    => 'requireWith:phone',
        'pay_pwd' => ['require', 'member' => 32, 'regex' => '/^.*$/'], // 字符串
        'pre_pwd' => 'require|confirm:pay_pwd',
    ];

    // 验证提示信息
    protected $message = [
        'current.in'      => '验证方式参数错误',
        'email.require'   => '缺少邮箱参数',
        'email.email'     => '邮箱参数错误',
        'phone.require'   => '缺少手机参数',
        'code.require'    => '缺少验证码参数',
        'pay_pwd.require' => '缺少支付密码参数',
        'pay_pwd.member'  => '支付密码参数错误',
        'pay_pwd.regex'   => '支付密码参数错误',
        'pre_pwd.require' => '缺少支付密码参数',
        'pre_pwd.confirm' => '密码与重复密码不一致',
    ];
}