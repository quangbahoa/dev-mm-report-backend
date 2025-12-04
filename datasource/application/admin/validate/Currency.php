<?php

namespace app\admin\validate;
use think\Validate;

class Currency extends Validate {

    protected $rule = [
        'currency_name' => 'require',
        'currency_symbol' => 'require',
        'currency_code' => 'require',
        'currency_exchange' => 'require',
//        'cid' => 'require',
    ];

    protected $message = [
        'currency_name.require' => '货币名称不能为空',
        'currency_symbol.require' => '符号不能为空',
        'currency_code.require' => '代码不能为空',
        'currency_exchange.require' => '汇率不能为空',
//        'cid.require' => '国家不能为空',
    ];
}
