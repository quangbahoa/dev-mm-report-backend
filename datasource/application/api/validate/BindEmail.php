<?php
namespace app\api\validate;
use think\Validate;

class BindEmail extends Validate
{
    protected $rule = [
        'id' => 'require',
//        'user_name' => 'require',
        'openid' => 'require',
        'email_code' => 'require',
        'email' => 'require',
    ];

    protected $message = [
        'id.require' => '缺少参数id',
//        'user_name.require' => '缺少参数用户名',
        'openid.require' => '缺少参数openid',
        'email_code.require' => '请填写邮箱验证码',
        'email.require' => '请输入正确的邮箱地址',
    ];


}

