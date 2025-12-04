<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

final class MemberOrderGetOrderInfo extends Validate
{
    // 当前验证的规则
    protected $rule = [
        'order_id'     => 'number',
        'order_number' => 'regex:^.*$',
        'type'         => 'in:1,2'
    ];

    // 验证提示信息
    protected $message = [
        'order_id.number'    => '缺少订单ID参数',
        'order_number.regex' => '缺少订单编号参数',
    ];
}