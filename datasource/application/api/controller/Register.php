<?php

namespace app\api\controller;

use app\api\model\Member as MemberModel;
use app\api\validate\RegisterEmail as RegisterEmailValidate;
use app\api\validate\RegisterPhone as RegisterPhoneValidate;
use app\common\model\EmailCode as EmailCodeModel;
use app\common\model\SmsCode as SmsCodeModel;
use app\Service\LockService;
use app\Service\SmsVerifyService;
use think\Db;
use function app\internal\phoneNumberCreate;

class Register extends Common
{
    /**
     * 邮箱注册
     * @return void
     * @throws \think\Exception
     */
    public function emailRegister()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $validate = new RegisterEmailValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $lock_key = 'register:email:' . input('post.email');
        LockService::checkLock($lock_key, 5);

        // 验证 邮箱验证码
        $checkSmsCode = (new EmailCodeModel())->checkSmsCode(input('post.email_code'), input('post.email'), 1);
        if ($checkSmsCode['status'] == 400) {
            datamsg(400, $checkSmsCode['mess']);
        }
        unset($checkSmsCode);

        // 验证 邮箱是否已存在
        if (Db::name('member')->where('email', input('post.email'))->count() > 1) {
            datamsg(400, lang('该邮箱已存在'));
        }

        $member = new MemberModel();
        $result = $member->doRegister([
            'country_code'    => (string)input('post.country_code'),
            'phone'           => '',
            'user_name'       => 'M' . date('Ymd') . rand(1000, 9999),
            'password'        => (string)input('post.password'),
            'qrcodeurl'       => '',
            'register_type'   => 5,
            'register_client' => (string)input('post.register_client'),
            'regtime'         => time(),
            'email'           => (string)input('post.email'),
            'type'            => 1,
            'inviter'         => (int)input('post.user_id'),
            'last_login_ip'   => getIP(),
        ]);
        datamsg($result['status'], $result['mess']);
    }

    public function phoneRegister()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $validate = new RegisterPhoneValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $phoneCountryCode = input('post.country_code', '84', 'trim');
        $phoneNumber      = trim(input('post.phone'));
        $phoneCode        = trim(input('post.phone_code'));
        $password         = trim(input('post.password'));
        $registerClient   = trim(input('post.register_client'));
        $inviter          = (int)input('post.user_id');

        // 生成手机号
        try {
            $phone = phoneNumberCreate($phoneNumber, $phoneCountryCode);
        } catch (\Exception $e) {
            datamsg(400, '电话号码格式错误');
        }

        // 验证 手机验证码
        try {
            SmsVerifyService::instance(SmsVerifyService::TYPE_MEMBER_REGISTER)->checkCode($phone, $phoneCode);
        } catch (\Exception $e) {
            datamsg(400, '验证码错误');
        }

        // 验证 手机号是否已存在
        if (
            (bool)Db::name('member')->where('auth_phone_country_code', $phone->countryCode())->where('auth_phone', $phone->number())->value(1)
            || (bool)Db::name('member')->where('auth_phone_country_code', '')->where('auth_phone', $phone->number())->value(1)
        ) {
            datamsg(400, lang('该手机号已存在'));
        }

        $result = (new MemberModel())->doRegister([
            'country_code'            => '',
            'phone'                   => '',
            'user_name'               => 'M' . date('Ymd') . rand(1000, 9999),
            'password'                => $password,
            'qrcodeurl'               => '',
            'register_type'           => MemberModel::REGISTER_TYPE_PHONE,
            'register_client'         => $registerClient,
            'regtime'                 => time(),
            'email'                   => '',
            'auth_phone_country_code' => $phone->countryCode(),
            'auth_phone'              => $phone->number(),
            'inviter'                 => $inviter,
            'last_login_ip'           => getIP(),
        ], 'Member.phoneRegister');

        SmsVerifyService::instance(SmsVerifyService::TYPE_FORGET_AND_SET_PASSWORD)->smsCodeUsed($phone, $phoneCode);

        datamsg($result['status'], $result['mess']);
    }

    /**
     * @param $country_code，国家编码
     * @param $email，邮箱
     * @param $phone，手机号
     * @param $phonecode，邮箱验证码
     * @param $password，密码
     * @param $repwd，确认密码
     * @param $type，类型，默认1
     * @param $xieyi，协议，默认1
     * @param $register_client
     * @deprecated 以弃 请使用 emailRegister
     * 会员注册
     */
    public function register()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $webconfig = $this->webconfig;
        $data      = input('post.');
        if ($data['type'] == 0) {
            $registerType = 1;
            if ($webconfig['is_phone'] == 1) {
                $smsCodeModel = new SmsCodeModel();
                $checkSmsCode = $smsCodeModel->checkSmsCode($data['phonecode'], $data['phone'], 1);
                if ($checkSmsCode['status'] == 400) {
                    datamsg(400, $checkSmsCode['mess']);
                }
            }

        } else {
            $registerType = 5;
            if ($webconfig['is_email'] == 1) {
                if (empty($data['phonecode'])) {
                    datamsg(400, lang("验证码不能为空"));
                }
//                if ($data['phonecode'] != '090966') {
//                    $emailCodeModel = new EmailCodeModel();
//                    $checkSmsCode   = $emailCodeModel->checkSmsCode($data['phonecode'], $data['email'], 1);
//                    if ($checkSmsCode['status'] == 400) {
//                        datamsg(400, $checkSmsCode['mess']);
//                    }
//                }
            }

        }

        if ($data['phone'] && Db::name('member')->where('phone', $data['phone'])->count() > 0) {
            datamsg(400, lang("手机号已被使用"));
        }

        $insertData = array(
            'country_code'    => $data['country_code'],
            'phone'           => $data['phone'],
            'user_name'       => 'M' . date('Ymd') . rand(1000, 9999),
            'password'        => $data['password'],
            'qrcodeurl'       => '',
            'register_type'   => $registerType,
            'register_client' => $data['register_client'],
            'regtime'         => time(),
            'email'           => $data['email'],
            'type'            => $data['type'],
            'inviter'         => $data['user_id'] ? $data['user_id'] : 0,
            'last_login_ip'   => getIP(),
        );
        $userModel  = new MemberModel();
        $result     = $userModel->doRegister($insertData);
        datamsg($result['status'], $result['mess']);

    }

}
