<?php
declare(strict_types=1);

namespace app\shop\validate;

use think\Validate;

class ShopApplyEmailCode extends Validate
{
    protected $rule = [
        'email' => 'require|email',
    ];

    protected $message = [
        'email.email' => 'Định dạng email không hợp lệ',
        'email.require' => 'Email không được để trống',
    ];
}