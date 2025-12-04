<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class OrderPurSure extends Validate
{
    // 当前验证的规则
    protected $rule = [
        'pur_id'     => 'require|number',
        'address_id' => 'number',
    ];

    // 验证提示信息
    protected $message = [
        'pur_id.require'   => '缺少购买商品参数',
        'pur_id.number'    => '缺少购买商品参数',
        'address_id.regex' => '收货地址参数错误',
    ];
}
