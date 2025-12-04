<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class MemberOrderIndex extends Validate
{
    // 当前验证的规则
    protected $rule = [
        'page'   => 'number',
        'size'   => 'number',
        'search' => 'regex:^.*$',
        'filter' => 'in:1,2,3,4,5,6,9',
    ];

    // 验证提示信息
    protected $message = [
        'page.number'  => '缺少页面参数',
        'size.number'  => '分页参数错误',
        'search.regex' => '搜索关键字格式错误',
        'filter.in'    => '参数错误',
    ];
}