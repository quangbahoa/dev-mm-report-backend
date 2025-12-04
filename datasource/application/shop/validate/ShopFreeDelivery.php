<?php
declare(strict_types=1);

namespace app\shop\validate;

use think\Validate;

class ShopFreeDelivery extends Validate
{
    protected $rule = [
        'opened'          => 'in:0,1',
        'threshold_price' => 'requireIf:opened,1|number',
    ];

    protected $message = [
        'opened.in'                 => '免费配送开关参数错误',
        'threshold_price.requireIf' => '请填写免费配送金额',
        'threshold_price.number'    => '免费配送金额必须为数字',
        'threshold_price.egt'       => '免费配送金额需大于1',
    ];

}