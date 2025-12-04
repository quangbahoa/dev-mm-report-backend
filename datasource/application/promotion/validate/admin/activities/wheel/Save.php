<?php
declare(strict_types=1);

namespace app\promotion\validate\admin\activities\wheel;

use think\Validate;

class Save extends Validate
{
    protected $rule = [
        'name'        => 'require',
        'description' => 'require',
        'coupon_ids'  => 'require|array|checkCouponIdsMaxLength:6',
    ];

    protected $message = [
        'name.require'                       => '活动名称不能为空',
        'description.require'                => '说明不能为空',
        'coupon_ids.require'                 => '请选择优惠券',
        'coupon_ids.array'                   => '优惠券格式不正确',
        'coupon_ids.checkCouponIdsMaxLength' => '优惠券不能超过6张',
    ];

    protected function checkCouponIdsMaxLength($value, $rule, $data)
    {
        return count($value) <= $rule;
    }
}