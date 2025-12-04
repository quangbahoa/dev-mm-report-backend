<?php
namespace app\admin\validate;
use think\Validate;

class SupplierAdmin extends Validate
{
    protected $rule = [
        'username' => 'require|unique:admin|regex:/^[a-zA-Z0-9]{5,17}$/',
        'password' => 'regex:/^[a-zA-Z0-9]{6,18}$/',
        'repwd' => 'requireWith:password|confirm:password|regex:/^[a-zA-Z0-9]{6,17}$/',
    ];

    protected $message = [
        'username.require' => '用户名必须',
        'username.unique' => '用户名已存在',
        'username.regex' => '长度在5-17位，字符、数字或下划线',
        'password.regex' => '6-18位，字符、数字或下划线',
        'repwd.requireWith' => '确认密码不能为空',
        'repwd.confirm' => '确认密码不正确',
        'repwd.regex' => '6-18位，字符、数字或下划线',
    ];

}