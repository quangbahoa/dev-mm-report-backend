<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class Payment extends Validate
{
    // 当前验证的规则
    protected $rule = [
        'order_number' => 'require',
        'paypwd'       => 'require',
    ];

    // 验证提示信息
    protected $message = [
        'order_number.require' => '参数错误',
        'paypwd.require'       => '参数错误',
    ];
}
