<?php
namespace app\shop\validate;
use think\Validate;

class ShopStorestaff extends Validate
{
    protected $rule = [
        'name' => 'require',
        'contact' => 'require',
        'phone' => 'require',
        'ss_id' => 'require',
    ];

    protected $message = [
        'name.require' => '员工姓名不能为空',
        'contact.require' => '员工联系方式不能为空',
        'phone' => '会员电话必填',
        'ss_id' => '请选择门店',
    ];
    

}