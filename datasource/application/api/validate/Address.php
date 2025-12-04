<?php

namespace app\api\validate;

use app\internal\validate\phoneNumber;
use think\Validate;

class Address extends Validate
{
    use phoneNumber;

    protected $regex = ['contacts' => '/^\p{L}+(\s\p{L}+)*$/u'];

    protected $rule = [
        // 'contacts'   => ['require', 'length:2,20', 'regex' => 'contacts'],
        'contacts'   => ['require', 'length:2,20'],
        'phone'      => 'require|number|phone:phonecode',
        'country_id' => 'require|number',
        'pro_id'     => 'require|number',
        'city_id'    => 'require|number',
        'area_id'    => 'number',
        'address'    => 'require|length:1,200',
        'is_default' => 'in:0,1'
    ];

    protected $message = [
        'contacts.require'   => '姓名不能为空',
        'contacts.length'    => '姓名为2到20个字符',
        // 'contacts.regex'     => '姓名格式不正确',
        'phone.require'      => '手机号不能为空',
        'phone.number'       => '手机号格式不正确',
        'country_id.require' => '请选择国家',
        'country_id.number'  => '请选择国家',
        'pro_id.require'     => '请选择省份',
        'pro_id.number'      => '请选择省份',
        'city_id.require'    => '请选择城市',
        'city_id.number'     => '请选择城市',
        'area_id.number'     => '请选择区县',
        'address.require'    => '地址不能为空',
        'address.length'     => '地址不能超过200个字符',
        'is_default.in'      => '设置为默认地址参数错误',
    ];
}
