<?php
declare(strict_types=1);

namespace app\shopapi\validate;

use think\Validate;

class PurchasePayPWD extends Validate
{
    protected $rule = [
        'password' => 'require',
    ];

    protected $message = [
        'password.require' => '参数错误',
        'password.number'  => '参数错误',
    ];
}