<?php

namespace app\supplieradmin\validate;

use think\Validate;

class Delivery extends Validate
{
    protected $rule = [
        'cid'     => 'require',
//        'cate_id' => 'require',
//        'price'   => 'require|float|gt:0',
        'first_price' => 'require|float|gt:0',
        'next_price' => 'require|float|gt:0',
    ];

    protected $message = [
        'cid.require'     => '国家不能为空',
//        'cate_id.require' => '分类不能为空',
//        'price.require'   => '价格不能为空',
//        'price.float'     => '价格只能为数字',
//        'price.gt'        => '价格必须大于0',
        'first_price.require' => '价格不能为空',
        'first_price.float' => '价格只能为数字',
        'first_price.gt' => '价格必须大于0',
        'next_price.require' => '价格不能为空',
        'next_price.float' => '价格只能为数字',
        'next_price.gt' => '价格必须大于0',
    ];

}