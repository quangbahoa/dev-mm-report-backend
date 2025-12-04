<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class Search extends Validate
{
    const SCENE_GOODS      = 'goods';
    const SCENE_SHOP_GOODS = 'shop_goods';
    const SCENE_SHOP       = 'shop';

    // 当前验证的规则
    protected $rule = [
        'page'         => 'number',
        'page_size'    => 'number',
        'keyword_name' => 'regex:^.*$',
        'min_price'    => 'float|egt:0',
        'max_price'    => 'float|egt:0',
        'sort_name'    => 'regex:^.*$',
        'sort_type'    => 'in:asc,desc',
        'goods_id'     => 'require|number',
        'keyword'      => 'regex:^.*$',
    ];

    // 验证提示信息
    protected $message = [
        'page.number'        => '缺少页面参数',
        'page_size.number'   => '分页参数错误',
        'keyword_name.regex' => '搜索关键字格式错误',
        'min_price.float'    => '最低价格格式错误',
        'min_price.egt'      => '最低价格格式错误',
        'max_price.float'    => '最高价格格式错误',
        'max_price.egt'      => '最高价格格式错误',
        'sort_name.in'       => '排序名称错误',
        'sort_type.in'       => '排序类型错误',
        'goods_id.required'  => '缺少参数',
        'goods_id.number'    => '缺少参数',
        'keyword.regex'      => '搜索关键字格式错误',
    ];

    // 验证场景 scene = ['edit'=>'name1,name2,...']
    protected $scene = [
        self::SCENE_GOODS      => ['page', 'page_size', 'keyword_name', 'min_price', 'max_price', 'sort_name', 'sort_type'],
        self::SCENE_SHOP_GOODS => ['page', 'page_size', 'goods_id', 'min_price', 'max_price', 'sort_name', 'sort_type'],
        self::SCENE_SHOP       => ['page', 'page_size', 'keyword', 'sort_name'],
    ];
}