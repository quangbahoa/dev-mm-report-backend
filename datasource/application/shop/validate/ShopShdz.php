<?php
namespace app\shop\validate;
use think\Validate;

class ShopShdz extends Validate

{
    protected $rule = [
//        'name' => 'require|between:2,20',
        'telephone'=>'require',
        'cty_id'=>'require',
//        'address'=>'require|between:1,200',
        'shop_id' => ['require','regex'=>'/^\+?[1-9][0-9]*$/'],
        'city_id'=>'require',
    ];

    protected $message = [
        'name.require' => '请填写收货人姓名',
//        'name.between' => '收货人姓名最多20个字符',
        'telephone.require' => '请填写联系手机号',
        'address.require' => '详细地址不能为空',
//        'address.between' => '详细地址最多200个字符',
        'cty_id.require' => '请选择国家',
        'city_id.require' => '请选择城市',
        'shop_id.require' => '缺少商家参数',
        'shop_id.regex' => '缺少商家参数',
    ];
    

}