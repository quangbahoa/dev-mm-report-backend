<?php
declare(strict_types=1);

namespace app\api\validate;

use app\internal\validate\phoneNumber;
use think\Validate;

class Login extends Validate
{
    use PhoneNumber;

    const SCENE_PHONE_CODE = 'phone_code';
    const SCENE_ACCOUNT    = 'account';

    protected $scene = [
        self::SCENE_PHONE_CODE => ['country_code', 'phone', 'phone_code'],
        self::SCENE_ACCOUNT    => ['account', 'password']
    ];

    protected $rule = [
        'account'      => 'require',
        'password'     => 'require',
        'country_code' => 'number',
        'phone'        => 'require|phone:country_code',
        'phone_code'   => 'require|number|length:6',
    ];

    protected $message = [
        'account.require'     => '账号不能为空',
        'password.require'    => '密码不能为空',
        'country_code.number' => '参数错误',
        'phone.require'       => '手机号不能为空',
        'phone.phone'         => '手机号格式错误',
        'phone_code.require'  => '验证码不能为空',
    ];
}