<?php
declare(strict_types=1);

namespace app\api\validate;

use app\internal\validate\phoneNumber;
use think\Validate;

class RegisterPhone extends Validate
{
    use phoneNumber;

    protected $rule = [
        'country_code' => 'number',
        'phone'        => 'require|phone:country_code',
        'phone_code'   => 'require',
        'password'     => 'require',
        'repwd'        => 'requireWith:password|confirm:password',
    ];

    protected $message = [
        'country_code.number' => '国家代码必须是数字',
        'phone.require'       => '手机号不能为空',
        'phone.phone'         => '手机号格式不正确',
        'phone_code.require'  => '验证码不能为空',
        'phone_code.number'   => '验证码必须是数字',
        'phone_code.length'   => '验证码必须是6位数字',
        'password.require'    => '密码不能为空',
        'repwd.requireWith'   => '确认密码不能为空',
        'repwd.confirm'       => '确认密码不正确',
    ];
}
