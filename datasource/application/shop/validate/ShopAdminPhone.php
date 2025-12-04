<?php
declare(strict_types=1);

namespace app\shop\validate;

use think\Validate;

class ShopAdminPhone extends Validate
{
    protected $rule = [
        'country_code' => 'require',
        'phone'        => 'require',
        'code'         => 'require',
        'phonecode'    => 'require',
    ];

    protected $message = [
        'country_code.require' => '请选择国家',
        'phone.require'        => '手机号不能为空',
        'code.require'         => '验证码不能为空',
        'phonecode.require'    => '验证码不能为空',
    ];
}