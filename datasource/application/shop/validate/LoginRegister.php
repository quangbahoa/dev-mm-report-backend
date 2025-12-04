<?php
declare(strict_types=1);

namespace app\shop\validate;

use app\internal\validate\phoneNumber;
use think\Validate;

class LoginRegister extends Validate
{
    use phoneNumber;

    protected $rule = [
        'code'     => 'require',
        'phone'    => 'require|phone',
        'password' => 'require',
        'pwd'      => ['requireWith:password', 'confirm:password'],
    ];

    protected $message = [
        'phone.require'    => 'Số điện thoại không được để trống',
        'code.require'     => 'Mã xác minh không được để trống',
        'password.require' => 'Mật khẩu không được để trống',
        'pwd.requireWith'  => 'Xác nhận mật khẩu không được để trống',
        'pwd.confirm'      => 'Xác nhận mật khẩu không khớp',
    ];
}