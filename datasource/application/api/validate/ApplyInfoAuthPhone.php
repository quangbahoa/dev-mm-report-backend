<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class ApplyInfoAuthPhone extends Validate
{
    protected $rule = [
        'country_code' => 'require',
        'phone' => 'require',
        'code' => 'require',
    ];

    protected $message = [
        'country_code.require' => '请选择国家',
        'phone.require' => '手机号不能为空',
        'code.require' => '验证码不能为空',
    ];
}