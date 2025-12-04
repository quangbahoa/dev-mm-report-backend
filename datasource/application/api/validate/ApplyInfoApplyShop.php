<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class ApplyInfoApplyShop extends Validate
{
    protected $rule = [
        'cate_id'     => ['require', 'number'],
        'shop_name'   => ['require'],
        'logo'        => ['require'],
        'apply_type'  => ['require', 'in:1,2'],
        'duty_number' => ['require', 'regex' => '/^\d{10}$|^\d{13}$/'],
        // 'invite_code' => ['require'],


        // 个人卖家
        'contacts'    => ['requireIf:apply_type,1'],
        'sfz_num'     => ['requireIf:apply_type,1', 'regex' => '/^\d{12}$/'],
        'sfzz_pic'    => ['requireIf:apply_type,1'],
        'sfzb_pic'    => ['requireIf:apply_type,1'],

        // 企业卖家
        'com_name'    => ['requireIf:apply_type,2'],
        'faren_name'  => ['requireIf:apply_type,2'],
        'fixed_phone' => ['requireIf:apply_type,2'],
        'zhizhao'     => ['requireIf:apply_type,2'],
//        'zhizhao_two' => ['requireIf:apply_type,2'],
    ];

    protected $message = [
        'cate_id.require'       => '经营类目不能为空',
        'cate_id.number'        => '经营类目参数错误',
        'shop_name.require'     => '店铺不能为空',
        'logo.require'          => '店铺logo不能为空',
        'apply_type.require'    => '店铺类型不能为空',
        'apply_type.in'         => '店铺类型参数错误',
        'duty_number.require'   => '税号不能为空',
        'duty_number.regex'     => '税号应为10位数字或13位数字',
        // 个人卖家
        'contacts.requireIf'    => '参数错误',
        'sfz_num.requireIf'     => '身份证号码应为12位数字',
        'sfz_num.regex'         => '身份证应为12位数字',
        'sfzz_pic.requireIf'    => '参数错误',
        'sfzb_pic.requireIf'    => '参数错误',
        // 企业卖家
        'com_name.requireIf'    => '参数错误',
        'faren_name.requireIf'  => '参数错误',
        'fixed_phone.requireIf' => '参数错误',
        'zhizhao.requireIf'     => '参数错误',
//        'zhizhao_two.requireIf' => '参数错误'
    ];
}