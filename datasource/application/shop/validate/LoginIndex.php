<?php
declare(strict_types=1);

namespace app\shop\validate;

use think\captcha\Captcha;
use think\Validate;

class LoginIndex extends Validate
{
    protected $rule = [
        'account'  => 'require',
        'password' => 'require',
        'captcha'  => 'require|checkCaptcha',
    ];

    protected $message = [
        'account.require'      => 'Tài khoản hoặc mật khẩu không được để trống',
        'password.require'     => 'Tài khoản hoặc mật khẩu không được để trống',
        'captcha.require'      => 'Lỗi mã xác minh',
        'captcha.checkCaptcha' => 'Lỗi mã xác minh',
    ];

    protected function checkCaptcha($value): bool
    {
        return $value !== '' && (new Captcha())->check($value);
    }
}