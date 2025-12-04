<?php
declare(strict_types=1);

namespace app\shop\validate;

use think\Validate;

class LoginFindPWD extends Validate
{
    protected $rule = [
        'phone'     => 'require',
        'phonecode' => 'require',
        'password'  => 'require',
        'repwd'     => ['requireWith:password', 'confirm:password'],
    ];

    protected $message = [
        'phone.require'     => 'Số điện thoại không được để trống',
        'phonecode.require' => 'Mã xác minh không được để trống',
        'password.require'  => 'Mật khẩu không được để trống',
        'repwd.requireWith' => 'Xác nhận mật khẩu không được để trống',
        'repwd.confirm'     => 'Xác nhận mật khẩu không khớp',
    ];
}