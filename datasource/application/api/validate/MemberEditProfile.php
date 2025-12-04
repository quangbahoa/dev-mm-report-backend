<?php
declare(strict_types=1);

namespace app\api\validate;

use think\Validate;

class MemberEditProfile extends Validate
{
    protected $rule = [
        'user_name' => 'length:1,20',
        'sex' => 'in:0,1,2',
        'birth' => 'regex:/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/',
    ];

    protected $message = [
        'user_name.length' => '昵称为1到20位字符',
        'sex.in' => '性别错误',
        'birth.regex' => '生日格式错误',
    ];
}