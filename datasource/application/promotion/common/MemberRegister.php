<?php
declare(strict_types=1);

namespace app\promotion\common;

use app\api\model\Member;
use app\common\model\EmailCode;

final class MemberRegister
{
    private EmailCode $emailCode;

    private function __construct()
    {
        $this->emailCode = (new EmailCode());
    }

    // public static function getRegisterUrl(string $phone, string $password, string $code): string
    public static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }
        return $instance;
    }

    /**
     * @param string $email
     * @param string $password
     * @param string $registerClient
     * @param string $ip
     * @return Member|null
     * @throws \RuntimeException
     */
    public function register(string $email, string $password, string $ip = '', string $registerClient = 'h5'): ?Member
    {
        // 验证 邮箱是否存在
        if (Member::get(['email' => $email]) !== null) {
            throw new \RuntimeException('该邮箱已存在');
        }

        // 注册
        $result = (new Member())->doRegister([
            'email'           => $email,
            'password'        => $password,
            'user_name'       => 'M' . date('Ymd') . rand(1000, 9999),
            'qrcodeurl'       => '',
            'register_type'   => 5, // 5、email注册
            'register_client' => $registerClient,
            'regtime'         => time(),
            'type'            => 1, // Member.emailRegister
            'last_login_ip'   => $ip,
        ]);

        if (!isset($result['status']) || (int)$result['status'] === 400) {
            throw new \RuntimeException($result['mess'] ?? '注册失败');
        }

        // 返回用户信息
        return Member::get(['email' => $email]);
    }

    /**
     * 发送验证码
     * @param string $email
     * @return void
     */
    public function sendEmailVerifyCode(string $email): void
    {
        $res = $this->emailCode->send($email, 1);
        if (!isset($res['status']) || (int)$res['status'] === 400) {
            throw new \RuntimeException($res['mess'] ?? '验证码发送失败');
        }
    }

    /**
     * 校验验证码
     * @param string $email
     * @param string $code
     * @return void
     * @throws \RuntimeException
     */
    public function checkEmailVerifyCode(string $email, string $code): void
    {
        $res = $this->emailCode->checkSmsCode($code, $email, 1);
        if (!isset($res['status']) || (int)$res['status'] === 400) {
            throw new \RuntimeException($res['mess'] ?? '验证码错误');
        }
    }
}