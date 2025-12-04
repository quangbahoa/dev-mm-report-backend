<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class OrderPurAddOrder extends Validate
{
    // 当前验证的规则
    protected $rule = [
        'pur_id' => 'require|number',
        'dz_id'  => 'require|number',
        'coupon' => 'number',
    ];

    // 验证提示信息
    protected $message = [
        'pur_id.require' => '缺少立即购买商品参数',
        'pur_id.number'  => '缺少立即购买商品参数',
        'dz_id.require'  => '缺少地址信息',
        'dz_id.number'   => '缺少地址信息',
        'coupon.number'  => '优惠券数据错误',
    ];
}