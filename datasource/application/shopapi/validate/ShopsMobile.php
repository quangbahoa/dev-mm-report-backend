<?php
declare(strict_types=1);

namespace app\shopapi\validate;

use think\Validate;

class ShopsMobile extends Validate
{
    protected $rule = [
        'country_code' => 'require',
        'phone'        => 'require',
        'code'         => 'require',
    ];

    protected $message = [
        'country_code.require' => '请选择国家',
        'phone.require'        => '手机号或验证码不能为空',
        'code.require'         => '手机号或验证码不能为空',
    ];
}
