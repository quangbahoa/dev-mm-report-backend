<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class AfterSaleApply extends Validate
{
    // 当前验证的规则
    protected $rule = [
        'order_number'   => 'require',
        'th_cate'        => 'require|number',
        'goods_quantity' => 'number',
        'reason_id'      => 'require|number',
        'th_content'     => 'max:150',
        'images'         => 'regex:^.*$',
        'is_refund_fee'  => 'number',
    ];

    // 验证提示信息
    protected $message = [
        'order_number.require'  => '缺少参数',
        'th_cate.require'       => '请选择退换服务类型',
        'th_cate.number'        => '请选择退换服务类型',
        'goods_quantity.number' => '参数错误',
        'reason_id.require'     => '请选择退换原因',
        'reason_id.number'      => '请选择退换原因',
        'th_content.max'        => '退换原因不能超过150个字符',
        'images.regex'          => '参数错误',
        'is_refund_fee.number'  => '参数错误',
    ];
}