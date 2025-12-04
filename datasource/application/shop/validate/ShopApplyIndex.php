<?php
declare(strict_types=1);

namespace app\shop\validate;

use think\Validate;

class ShopApplyIndex extends Validate
{
    protected $rule = [
        'cate_id'     => ['require', 'number'],
        'shop_name'   => ['require', 'length:2,20'],
        'logo'        => ['require'],
        'apply_type'  => ['require', 'in:1,2'],
        'duty_number' => ['require', 'regex' => '/^\d{10}$|^\d{13}$/'],
        'email'       => ['require', 'email'],
        'email_code'  => ['require'],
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
        'zhizhao_two' => ['requireIf:apply_type,2'],
    ];

    protected $message = [
        'cate_id.require'       => 'Danh mục kinh doanh không được để trống',
        'cate_id.number'        => 'Danh mục kinh doanh không hợp lệ',
        'shop_name.require'     => 'Tên cửa hàng không được để trống',
        'logo.require'          => 'Logo cửa hàng không được để trống',
        'apply_type.require'    => 'Loại cửa hàng không được để trống',
        'apply_type.in'         => 'Loại cửa hàng không hợp lệ',
        'duty_number.require'   => 'Mã số thuế không được để trống',
        'duty_number.regex'     => 'Mã số thuế phải gồm 10 hoặc 13 chữ số',
        'email.require'         => 'Email không được để trống',
        'email.email'           => 'Định dạng email không chính xác',
        'email_code.require'    => 'Mã xác minh email không được để trống',
        // 个人卖家
        'contacts.requireIf'    => 'Tên không được để trống',
        'sfz_num.requireIf'     => 'Số CCCD phải gồm 12 chữ số',
        'sfz_num.regex'         => 'CCCD phải gồm 12 chữ số',
        'sfzz_pic.requireIf'    => 'Ảnh mặt trước của CCCD không được để trống',
        'sfzb_pic.requireIf'    => 'Ảnh mặt sau của CCCD không được để trống',
        // 企业卖家
        'com_name.requireIf'    => 'Tên công ty không được để trống',
        'faren_name.requireIf'  => 'Tên người đại diện pháp lý không được để trống',
        'fixed_phone.requireIf' => 'Số điện thoại cố định không được để trống',
        'zhizhao.requireIf'     => 'Ảnh giấy phép kinh doanh không được để trống',
        'zhizhao_two.requireIf' => 'Ảnh giấy phép kinh doanh không được để trống',
    ];
}