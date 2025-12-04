<?php

namespace app\api\controller;

use app\api\validate\SmsCode as SmsCodeValidate;
use app\common\model\SmsCode as SmsCodeModel;
use app\Service\LockService;
use app\Service\SmsVerifyService;
use think\Db;
use function app\internal\phoneNumberCreate;

class SmsCode extends Common
{


    /**
     * TODO 删除
     *
     * 发送验证码
     * @param $country_code，国别码
     * @param $phone，手机号
     * @param $type，类型：11手机号认证
     * @return \think\Response
     */
    public function sendOldDelete()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $userId        = $tokenRes['user_id'];
        $data['phone'] = input('param.phone');
        $data['type']  = input('param.type');
        $validate      = $this->validate($data, 'SmsCode.send');
        if ($validate !== true) {
            datamsg(400, $validate);
        }

        $countryCode = input('post.country_code');

        // 验证码类型：11:买家认证手机号
        switch ($data['type']) {
            case 11: // 认证手机号
                $re  = Db::name('shop_admin')->where('phone', $data['phone'])->find();
                $res = Db::name('member')->where('phone', $data['phone'])->where('id', 'neq', $userId)->find();
                if ($re || $res) {
                    datamsg(0, '手机号已存在');
                }
                break;
        }
        $data['sms_code'] = create_sms_code();
        $data['ip']       = request()->ip();

//        $message_password = get_config_value('message_password');
//        if(!isset($message_password) || empty($message_password)){
//            datamsg(400,'后台配置密码不能为空');
//        }
        $smsCodeModel = new SmsCodeModel();
        $sendRes      = $smsCodeModel->send($data['phone'], $data['type'], $countryCode);
//        datamsg($sendRes['status'],$sendRes['mess']);

        $res = $smsCodeModel::create($data);
        if ($res) {
            datamsg(200, '验证码发送成功', ['code' => $data['sms_code']]);
        } else {
            datamsg(400, '验证码发送失败');
        }
    }

    /**
     * 发送验证码
     *
     * @return \think\Response
     * @throws \Exception
     */
    public function send()
    {
        $data['country_code'] = input('param.country_code', '84', 'trim');
        $data['phone']        = trim(input('param.phone'));
        $data['type']         = (int)input('param.type');

        $validate = (new SmsCodeValidate())->scene(SmsCodeValidate::SCENE_SEND);
        if ($validate->check($data) === false) {
            datamsg(400, $validate->getError());
        }

        try {
            $phone = phoneNumberCreate($data['phone'], $data['country_code']);
        } catch (\Exception $e) {
            datamsg(400, '手机号码格式错误');
        }

        $lock_key = 'sms:send:' . $phone->number();
        LockService::checkLock($lock_key, 10);

        // 验证码类型：1:注册,2:短信快捷登录,3:找回密码，修改密码,4:修改资料短信验证，5:修改手机号,6:修改手机号认证原手机,10:个人中心手机号认证(COD用)
        // 验证码类型：21:买家手机号注册
        switch ((int)$data['type']) {
            case 1: // 商家注册
                if (
                    (bool)Db::name('shop_admin')->where('country_code', $phone->countryCode())->where('phone', $phone->number())->value('1')
                    || (bool)Db::name('shop_admin')->where('country_code', '')->where('phone', $phone->number())->value('1')
                ) {
                    datamsg(400, '该手机号已注册');
                }
                break;
            case 2: // 商家短信快捷登录
            case 3: // 找回密码,修改密码
            case 4: // 修改资料短信验证
            case 6: // 修改手机号认证原手机
                if (
                    (bool)Db::name('shop_admin')->where('country_code', $phone->countryCode())->where('phone', $phone->number())->value('1') === false
                    && (bool)Db::name('shop_admin')->where('country_code', '')->where('phone', $phone->number())->value('1') === false
                ) {
                    datamsg(400, '账号不存在');
                }
                break;
            case 5: // 修改手机号
                if (
                    (bool)Db::name('shop_admin')->where('country_code', $phone->countryCode())->where('phone', $phone->number())->value('1')
                    || (bool)Db::name('shop_admin')->where('country_code', '')->where('phone', $phone->number())->value('1')
                    || (bool)Db::name('member')->where('country_code', $phone->countryCode())->where('phone', $phone->number())->value(1)
                    || (bool)Db::name('member')->where('country_code', '')->where('phone', $phone->number())->value(1)
                    || (bool)Db::name('user')->where('country_code', $phone->countryCode())->where('phone', $phone->number())->value(1)
                    || (bool)Db::name('user')->where('country_code', '')->where('phone', $phone->number())->value(1)
                ) {
                    datamsg(400, '手机号已存在');
                }
                break;
            case 10: // 个人中心手机号认证
            case SmsVerifyService::TYPE_MEMBER_REGISTER: // 买家注册
                if (
                    (bool)Db::name('member')->where('auth_phone_country_code', $phone->countryCode())->where('auth_phone', $phone->number())->value(1)
                    || (bool)Db::name('member')->where('auth_phone_country_code', '')->where('auth_phone', $phone->number())->value(1)
                ) {
                    datamsg(400, '该手机号已被绑定');
                }
                break;
            case SmsVerifyService::TYPE_MEMBER_SMS_LOGIN:
                break;
            case SmsVerifyService::TYPE_MEMBER_FORGET_AND_SET_PASSWORD:
            case SmsVerifyService::TYPE_MEMBER_CHANGE_EMAIL:
            case SmsVerifyService::TYPE_MEMBER_SET_PAY_PASSWORD:
            case SmsVerifyService::TYPE_MEMBER_CHANGE_PHONE:
                if (
                    (bool)Db::name('member')->where('auth_phone_country_code', $phone->countryCode())->where('auth_phone', $phone->number())->value(1) === false
                    && (bool)Db::name('member')->where('auth_phone_country_code', '')->where('auth_phone', $phone->number())->value(1) === false
                ) {
                    datamsg(400, '账号不存在');
                }
                break;
            case SmsVerifyService::TYPE_MEMBER_CHANGE_PHONE_NEW_PHONE:
                if (
                    (bool)Db::name('member')->where('auth_phone_country_code', $phone->countryCode())->where('auth_phone', $phone->number())->value(1)
                    || (bool)Db::name('member')->where('auth_phone_country_code', '')->where('auth_phone', $phone->number())->value(1)
                ) {
                    datamsg(400, '该手机号已被绑定');
                }
                break;
            default:
                datamsg(400, '验证码类型参数错误');
        }

        try {
            SmsVerifyService::instance($data['type'])->sendCode($phone, request()->ip());
        } catch (\Exception $e) {
            datamsg(400, $e->getMessage());
        }

        datamsg(200, '验证码发送成功');
    }

    /**
     * 检验短信验证码
     * @param $sms_code，验证码
     * @param $phone，手机号
     * @param $type， 类型
     * @return void
     */
    public function checkSmsCode()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $validate = (new SmsCodeValidate())->scene(SmsCodeValidate::SCENE_CHECK);
        if ($validate->check(input('post.')) === false) {
            datamsg(400, $validate->getError());
        }

        $countryCode = input('post.country_code', 84, 'trim');
        $phoneNumber = trim(input('post.phone'));
        $smsCode     = trim(input('post.sms_code'));
        $type        = (int)input('post.type', '2');

        try {
            $phone = phoneNumberCreate($phoneNumber, $countryCode);
        } catch (\Exception $e) {
            datamsg(400, '手机号码格式错误');
        }

        try {
            SmsVerifyService::instance($type)->checkCode($phone, $smsCode);
        } catch (\Exception $e) {
            datamsg(400, $e->getMessage());
        }

        datamsg(200, '验证码有效');
    }
}
