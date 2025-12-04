<?php
namespace app\supplierapi\validate;
use think\Validate;

class Promotion extends Validate
{
    protected $rule = [
        'activity_name' => 'require|max:30',
        'type'=>'require|eq:1',
        'start_time'=>'require',
        'end_time'=>'require',
        'info_id'=>'require',
        'shop_id'=>['require','regex'=>'/^\+?[1-9][0-9]*$/'],
        'pic_url'=>'require'
    ];

    protected $message = [
        'activity_name.require' => '活动名称不能为空',
        'activity_name.max' => '活动名称最多30个字符',
        'type.require' => '请选择促销活动类型',
        'type.eq' => '请选择促销活动类型',
        'start_time.require' => '开始时间不能为空',
        'end_time.require' => '结束时间不能为空',
        'info_id.require' => '请选择商品',
        'shop_id.require' => '缺少商家参数',
        'shop_id.regex' => '缺少商家参数',
        'pic_url.require' => '请上传活动宣传图',
    ];

}