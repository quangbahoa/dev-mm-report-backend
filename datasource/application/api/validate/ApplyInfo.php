<?php
namespace app\api\validate;
use think\Validate;

class ApplyInfo extends Validate
{
    protected $rule = [
        'cate_id' => 'require|number',
        'shop_name' => 'require',
        'logo' => 'require',
        'apply_type' => 'require|in:1,2',
//        'sfz_num' => ['length'=>12,'regex'=>'/^\+?[1-9][0-9]*$/'],
//        'duty_number' => ['require','regex'=>'/^[0-9a-zA-Z]{11}$|^[0-9a-zA-Z]{13}$/'],
        'duty_number' => ['require','regex'=>'/^\d{10}$|^\d{13}$/'],
    ];

    protected $message = [
        'cate_id.require' => '经营类目不能为空',
        'cate_id.number' => '经营类目参数错误',
        'shop_name.require' => '店铺不能为空',
        'logo.require' => '店铺logo不能为空',
        'apply_type.require' => '店铺类型不能为空',
        'apply_type.in' => '店铺类型参数错误',
//        'sfz_num.length' => '身份证号码应为12位数字',
//        'sfz_num.regex' => '身份证号码应为12位数字',
        'duty_number.require' => '税号不能为空',
        'duty_number.regex' => '税号应为10位数字或13位数字',
    ];

}
