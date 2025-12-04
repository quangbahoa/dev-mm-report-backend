<?php

namespace app\admin\validate;
use think\Validate;

class ShopCommission extends Validate {

    protected $rule = [
        'order_deal_rate' => 'require|between:0,100',
        'profit_rate' => 'require|between:0,100',
//        'type' => 'require|in:1,2',
        'status' => 'require|in:1,2',
    ];

    protected $message = [
        'order_deal_rate.require' => '完成率不能为空',
        'order_deal_rate.between' => '完成率只能在0到100之间',
        'profit_rate.require' => '佣金比例不能为空',
        'profit_rate.between' => '佣金比例只能在0到100之间',
//        'type.require' => '请选择分销级别',
//        'type.in' => '分销级别参数错误',
        'status.require' => '请选择开启状态',
        'status.in' => '开启状态参数错误',
    ];
}
