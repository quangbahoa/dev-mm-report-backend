<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class OrderPurBuy extends Validate
{
    // 当前验证的规则
    protected $rule = [
        'shop_id'        => 'require',
        'goods_id'       => 'require',
        'goods_attr'     => ['regex' => '/^(\s*|(?:\s*[1-9]\d*(?:(_\s?)*[1-9]\d*)*(_\s?)*\s*)?)$/'],
        'num'            => 'number|between:1,999',
        'goods_type'     => 'number|in:1,2',
        'place_goods_id' => 'requireIf:goods_type,2|number',
        'invite_code'    => 'max:250|regex:^.*$',
    ];

    // 验证提示信息
    protected $message = [
        'shop_id.require'          => '缺少店铺id参数',
        'goods_id.require'         => '缺少商品id参数',
        'goods_attr.regex'         => '商品属性参数错误',
        'num.number'               => '商品数量参数格式错误',
        'num.between'              => '商品数量参数格式错误',
        'goods_type.number'        => '商品类型参数格式错误',
        'goods_type.in'            => '商品类型参数错误',
        'place_goods_id.requireIf' => '缺少秒杀商品id参数',
        'place_goods_id.number'    => '秒杀商品id参数格式错误',
        'invite_code.max'          => '邀请码参数错误',
        'invite_code.regex'        => '邀请码参数错误',
    ];
}