<?php
declare(strict_types=1);

namespace app\api\validate;

use app\internal\validate\phoneNumber;
use think\Validate;

class SmsCode extends Validate
{
    use phoneNumber;

    const SCENE_SEND = 'send';
    const SCENE_CHECK = 'check';

    protected $scene = [
        self::SCENE_SEND => ['country_code', 'phone', 'type'],
        self::SCENE_CHECK => ['country_code', 'phone', 'sms_code', 'type' => 'number'],
    ];

    protected $rule = [
        'country_code' => 'number',
        'phone'        => 'require|phone:country_code',
        'sms_code'     => 'require|number|length:6',
        'type'         => 'require|number',
    ];

    protected $message = [
        'country_code.number' => '参数错误',
        'phone.require'       => '手机号不能为空',
        'phone.phone'         => '手机号格式错误',
        'sms_code.require'    => '验证码不能为空',
        'sms_code.number'     => '验证码格式错误',
        'sms_code.length'     => '验证码为6位数字',
    ];
}
