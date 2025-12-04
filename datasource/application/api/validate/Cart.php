<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

/**
 * 购物车验证器
 * Class Cart
 * @package app\api\validate
 */
class Cart extends Validate
{
    const SCENE_ADD  = 'add';
    const SCENE_EDIT = 'edit';
    const SCENE_DEL  = 'del';

    // 当前验证的规则
    protected $rule = [
        'cart_id'    => 'require',
        'shop_id'    => 'require',
        'goods_id'   => 'require',
        'goods_attr' => ['regex' => '/^(\s*|(?:\s*[1-9]\d*(?:(_\s?)*[1-9]\d*)*(_\s?)*\s*)?)$/'],
        'num'        => 'number|between:1,999',
    ];

    // 验证提示信息
    protected $message = [
        'cart_id.require'  => '缺少购物车参数',
        'cart_id.number'   => '购物车参数错误',
        'cart_id.regex'    => '购物车参数错误',
        'shop_id.require'  => '缺少店铺id参数',
        'goods_id.require' => '缺少商品id参数',
        'goods_attr.regex' => '商品属性参数错误',
        'num.number'       => '商品数量参数格式错误',
        'num.between'      => '商品数量参数格式错误',
    ];

    protected $scene = [
        self::SCENE_ADD  => ['shop_id', 'goods_id', 'goods_attr', 'num'],
        self::SCENE_EDIT => ['cart_id' => 'require|number', 'num', 'goods_attr'],
        self::SCENE_DEL  => [
            'cart_id' => 'require|regex:^(?:\s*[1-9]\d*(?:(,\s?)*[1-9]\d*)*(,\s?)*\s*)?$', // 兼容前端允许前后空格和 {$id},, {$cart_id}, , , 这样的格式
        ],
    ];
}