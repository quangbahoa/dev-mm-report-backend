<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

/**
 * 店铺商品验证器
 */
class ShopsGoods extends Validate
{
    // 当前验证的规则
    protected $rule = [
        'page'      => 'number',
        'page_size' => 'number',
        'keywords'  => 'regex:^.*$',
        'min_price' => 'float|egt:0',
        'max_price' => 'float|egt:0',
        'sort_name' => 'in:recommend,sale,new,price',
        'sort_type' => 'in:asc,desc',
    ];

    // 验证提示信息
    protected $message = [
        'page.number'      => '缺少页面参数',
        'page_size.number' => '分页参数错误',
        'keywords.regex'   => '搜索关键字格式错误',
        'min_price.float'  => '最低价格格式错误',
        'min_price.egt'    => '最低价格格式错误',
        'max_price.float'  => '最高价格格式错误',
        'max_price.egt'    => '最高价格格式错误',
        'sort_name.in'     => '排序名称错误',
        'sort_type.in'     => '排序类型错误',
    ];
}