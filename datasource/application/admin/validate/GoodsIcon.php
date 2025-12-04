<?php

namespace app\admin\validate;
use think\Validate;

class GoodsIcon extends Validate {

    protected $rule = [
        'img' => 'require',
        'type' => 'require',
    ];

    protected $message = [
        'img.require' => '图片不能为空',
        'type.require' => '位置不能为空',
    ];
}
