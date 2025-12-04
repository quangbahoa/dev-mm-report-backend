<?php

namespace app\api\controller;

use app\common\model\EmailCode as EmailCodeModel;
use app\common\model\SmsCode as SmsCodeModel;
use app\Service\LockService;
use think\Cache;

class Open extends Common
{
    public function __construct()
    {
        parent::__construct();

        $key = input('key');
        if ($key != 'pMksD2Fj26NEKAPRN2KJfZ7hy4SqubFw') {
            abort(404);
        }
    }

    public function sendSms()
    {
        $phone = input('phone');
        $code = input('code');
        if ($phone == ''){
            datamsg(400, '手机号不能为空');
        }

        $lock_key = 'sms:send:'.$phone;
        LockService::checkLock($lock_key, 3);


        // 发送频率验证
        $date = date('Ymd');
        $key = "phone_send_limit:{$phone}:{$date}";

        $count = Cache::get($key, 0);

        $dayMaxCount = get_config_value('maxcodenum');
        if($count >= $dayMaxCount){
            datamsg(400,'发送失败，今日发送次数已达到最大限制');
        }

        if (!Cache::has($key)) {
            // 设置键，并让它在当天 23:59:59 过期
            $expireTime = strtotime('tomorrow') - time();
            Cache::set($key, 1, $expireTime);
        } else {
            // 递增计数
            Cache::inc($key);
        }

        $sendRes = send_sms_new($phone, $code.'', 'muamau_otp_web');
        if($sendRes['code'] == "Success"){
            datamsg(200,'验证码发送成功');
        }
        datamsg(400,'验证码发送失败');
    }

    public function sendEmail()
    {
        $email = input('param.email');

        if ($email == ''){
            datamsg(400, '邮箱不能为空');
        }

        $lock_key = 'email:send:'.$email;
        LockService::checkLock($lock_key, 3);

        // 发送频率验证
        $date = date('Ymd');
        $key = "email_send_limit:{$email}:{$date}";

        $count = Cache::get($key, 0);

        $dayMaxCount = get_config_value('maxcodenum');
        if($count >= $dayMaxCount){
            datamsg(400,'发送失败，今日发送次数已达到最大限制');
        }

        if (!Cache::has($key)) {
            // 设置键，并让它在当天 23:59:59 过期
            $expireTime = strtotime('tomorrow') - time();
            Cache::set($key, 1, $expireTime);
        } else {
            // 递增计数
            Cache::inc($key);
        }

        $sendRes = send_email($email, input('code'));
        if ($sendRes){
            datamsg(200, '验证码发送成功');
        }
        datamsg(400, '验证码发送失败');
    }
}
