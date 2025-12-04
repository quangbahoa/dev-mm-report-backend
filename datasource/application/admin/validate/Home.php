<?php

namespace app\admin\validate;
use think\Validate;

class Home extends Validate {

    protected $rule = [
        'title' => 'require',
        'img' => 'require',
    ];

    protected $message = [
        'title.require' => '名称不能为空',
        'img.require' => '图片不能为空',
    ];
}
