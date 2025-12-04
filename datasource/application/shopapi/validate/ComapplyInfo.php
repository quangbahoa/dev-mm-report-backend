<?php

namespace app\shopapi\validate;

use think\Validate;

class ComapplyInfo extends Validate
{
    protected $rule = [
        'apply_type'  => 'require|in:1,2',
        'shop_name'   => 'require|unique:shops|length:2,20',
        'cid'         => 'require',
        'logo'        => 'require',
        'duty_number' => ['require', 'regex' => '/^\d{10}$|^\d{13}$/'],

        'contacts' => 'require',
        // 'telephone' => 'require',
        'sfz_num'  => 'require',
        'sfzz_pic' => 'require',
        'sfzb_pic' => 'require',

        'com_name'    => 'require',
        'fixed_phone' => 'require',
        'faren_name'  => 'require',
        'zhizhao'     => 'require',
        //        'zhizhao_two'=>'require',
    ];

    protected $message = [
        'apply_type.require' => '入驻类型不能为空',
        'apply_type.in'      => '入驻类型格式错误',
        'shop_name.require'  => '店铺名称不能为空',
        'shop_name.unique'   => '店铺名称已存在',
        'shop_name.length'   => '店铺名称只能为2到20个字符',
        'cid.require'        => '请选择经营类目信息',
        'logo.require'       => '请上传店铺logo照片',
        'duty_number.require' => '税号不能为空',
        'duty_number.regex'  => '税号应为10位数字或13位数字',

        'contacts.require' => '联系人姓名不能为空',
        // 'telephone.require' => '手机号不能为空',
        'sfz_num.require'  => '身份证号不能为空',
        'sfzz_pic.require' => '请上传身份证正面照片',
        'sfzb_pic.require' => '请上传身份证背面照片',

        'com_name.require'    => '公司名称不能为空',
        'fixed_phone.require' => '公司固定电话不能为空',
        'faren_name.require'  => '法人姓名不能为空',
        'zhizhao.require'     => '请上传营业执照照片',
        //        'zhizhao_two.require' => '请上传营业执照背面照片',
    ];

    protected $scene = [
        'user'    => ['apply_type', 'shop_name', 'cid', 'logo','duty_number', 'contacts',/*'telephone',*/'sfz_num', 'sfzz_pic', 'sfzb_pic'],
        'company' => ['apply_type', 'shop_name', 'cid', 'logo','duty_number', 'com_name', 'fixed_phone', 'faren_name', 'zhizhao'],
    ];
}
