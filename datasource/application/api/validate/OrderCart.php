<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

/**
 * 购物车购买确认订单
 */
class OrderCart extends Validate
{
    const SCENE_BUY       = 'buy';
    const SCENE_SURE      = 'sure';
    const SCENE_ADD_ORDER = 'add_order';

    // 当前验证的规则
    protected $rule = [
        'cart_idres' => 'require|regex:^(?:\s*[1-9]\d*(?:(,\s?)*[1-9]\d*)*(,\s?)*\s*)?$', // 兼容前端允许前后空格和 {$id},, {$cart_id}, , , 这样的格式
    ];

    // 验证提示信息
    protected $message = [
        'cart_idres.require' => '缺少购物车信息参数',
        'cart_idres.regex'   => '购物车信息参数错误',
        'address_id.number'  => '收货地址参数错误',
        'dz_id.require'      => '缺少收货地址参数',
        'dz_id.number'       => '收货地址参数错误',
        'coupon.regex'       => '优惠券参数错误',
    ];

    // 验证场景 scene = ['edit'=>'name1,name2,...']
    protected $scene = [
        self::SCENE_BUY       => ['cart_idres'],
        self::SCENE_SURE      => ['cart_idres', 'address_id' => 'number'],
        self::SCENE_ADD_ORDER => ['cart_idres', 'dz_id' => 'require|number', 'coupon' => 'regex:^(?:\s*[1-9]\d*(?:(,\s?)*[1-9]\d*)*(,\s?)*\s*)?$'],
    ];
}