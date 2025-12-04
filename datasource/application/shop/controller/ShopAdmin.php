<?php

namespace app\shop\controller;

use app\common\model\EmailCode;
use app\internal\phoneNumber\CommonPhoneNumber;
use app\Service\SmsVerifyService;
use app\shop\validate\ShopAdminPhone as PhoneValidate;
use think\Db;
use function app\internal\phoneNumberCreate;

class ShopAdmin extends Common
{
    /**
     * 修改手机号码
     * @return mixed|\think\response\Json
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function phone()
    {
        $admin_id = session('shopadmin_id');
        if (request()->isPost()) {
            $validate = new PhoneValidate();
            if (!$validate->check(input('post.'))) {
                return json(['status' => 0, 'mess' => $validate->getError()]);
            }
            unset($validate);

            $country_code = trim(input('post.country_code/s', '84'));
            $phone        = trim(input('post.phone/s'));
            $code         = trim(input('post.code/s')); // 原手机 验证码
            $phone_code   = trim(input('post.phonecode/s')); // 新手机 验证码

            $shop_admin  = Db::name('shop_admin')->where('id', $admin_id)->find();
            $admin_phone = new CommonPhoneNumber($shop_admin['phone'], $shop_admin['country_code'] ?: '84');

            try {
                $phone = phoneNumberCreate($phone, $country_code);
            } catch (\Exception $e) {
                datamsg(400, lang("电话号码格式错误"), ['status' => 400]);
            }

            try {
                // 验证原手机号
                SmsVerifyService::instance(SmsVerifyService::TYPE_CHECK_PHONE)->checkCode($admin_phone, $code);
                // 验证新手机号
                SmsVerifyService::instance(SmsVerifyService::TYPE_CHANGE_PHONE)->checkCode($phone, $phone_code);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => '验证码错误']);
            }

            if ($shop_admin['country_code'] === $phone->countryCode() && $shop_admin['phone'] === $phone->number()) {
                return json(['status' => 0, 'mess' => '新手机号与旧手机号不能相同']);
            }

            if (Db::name('shop_admin')->where('country_code', $phone->countryCode())->where('phone', $phone->number())->count() > 0) {
                return json(['status' => 0, 'mess' => '手机号已存在']);
            }

            // 判断是否已经绑定 进货平台
            $user = Db::name('user')->where('shop_admin_id', $admin_id)->find();
            if (
                $user !== null
                && Db::name('user')->where('id', '<>', $user['id'])->where('country_code', $phone->countryCode())->where('phone', $phone->number())->count() > 0
            ) {
                return json(['status' => 0, 'mess' => '手机号已存在']);
            }

            // 启动事物
            Db::startTrans();
            try {
                // 更改手机端需要多端同步
                // 更新商家账户
                Db::name('shop_admin')->where('id', $admin_id)->update(['country_code' => $phone->countryCode(), 'phone' => $phone->number()]);
                // 更新买家账户
                Db::name('member')->where('shop_admin_id', $admin_id)->update(['country_code' => $phone->countryCode(), 'phone' => $phone->number()]);
                // 更新进货平台账户
                if ($user !== null) {
                    Db::name('user')->where('id', $user['id'])->update(['country_code' => $phone->countryCode(), 'phone' => $phone->number()]);
                }
                // 提交事务
                Db::commit();

                return json(['status' => 1, 'mess' => '更换登录手机号成功']);
            } catch (\Exception $e) {
                Db::rollback();

                return json(['status' => 0, 'mess' => '更换登录手机号失败']);
            }
        }

        $shop_admin = Db::name('shop_admin')->where('id', $admin_id)->find();
        $messtime   = Db::name('config')->where('ename', 'messtime')->value('value');
        $country    = Db::name('country')->where('checked', 1)->select();

        $this->assign('country', $country);
        $this->assign('shop_admin', $shop_admin);
        $this->assign('messtime', $messtime);

        return $this->fetch();
    }


    //修改手机号码
    // public function phoneOld(){
    //     $admin_id = session('shopadmin_id');
    //     if(request()->isPost()){
    //         if(input('post.phone')){
    //             $phone = input('post.phone');
    //             $infos = Db::name('shop_admin')->where('phone',$phone)->find();
    //             if(!$infos){
    //                 $adminphone = Db::name('shop_admin')->where('id',$admin_id)->value('phone');
    //                 if($adminphone != $phone){
    //                     if(input('post.code') || input('post.phonecode')){
    //                         $code = input('post.code');
    //                         $phone_code = input('post.phonecode');
    //                         $smsCodeModel = new SmsCode();
    //                         $checkCode = $smsCodeModel->checkSmsCode($code, $adminphone, 6);
    //                         $checkSmsCode = $smsCodeModel->checkSmsCode($phone_code, $phone, 5);
    //                         if($checkCode['status'] == 1 && $checkSmsCode['status'] == 1){
    //                             // 启动事务
    //                             Db::startTrans();
    //                             try{
    //                                 //更新商家账户
    //                                 Db::name('shop_admin')->where('id',$admin_id)->update(['phone'=>$phone]);
    //                                 //更新买家账户
    //                                 Db::name('member')->where('shop_admin_id',$admin_id)->update(['phone'=>$phone]);
    //                                 //更新进货平台账户
    //                                 Db::name('user')->where('shop_admin_id',$admin_id)->update(['phone'=>$phone]);
    //
    //                                 // 提交事务
    //                                 Db::commit();
    //                                 $value = array('status'=>1,'mess'=>'更换登录手机号成功');
    //                             } catch (\Exception $e) {
    //                                 // 回滚事务
    //                                 Db::rollback();
    //                                 $value = array('status'=>0,'mess'=>'更换登录手机号失败');
    //                             }
    //                         }else{
    //                             $value = array('status'=>0,'mess'=>'验证码错误');
    //                         }
    //                     }else{
    //                         $value = array('status'=>0, 'mess'=>'请填写手机验证码');
    //                     }
    //                 }else{
    //                     $value = array('status'=>0, 'mess'=>'新手机号与旧手机号不能相同');
    //                 }
    //             }else{
    //                 $value = array('status'=>0, 'mess'=>'手机号已存在');
    //             }
    //         }else{
    //             $value = array('status'=>0, 'mess'=>'请填写正确的手机号码');
    //         }
    //         return json($value);
    //     }else{
    //         $peizhi = Db::name('config')->where('ename','messtime')->field('value')->find();
    //         $admin_phone = Db::name('shop_admin')->where('id',$admin_id)->value('phone');
    //         $this->assign('admin_phone',$admin_phone);
    //         $this->assign('messtime',$peizhi['value']);
    //         return $this->fetch();
    //     }
    // }

    /**
     * 修改邮箱
     * @return mixed|\think\response\Json
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function email()
    {
        $admin_id = session('shopadmin_id');
        if (request()->isPost()) {
            $validate = validate('ShopAdminEmail');
            if (!$validate->check(input('post.'))) {
                return json(['status' => 0, 'mess' => $validate->getError()]);
            }
            unset($validate);
            $email      = trim((string) input('post.email'));
            $code       = trim((string) input('post.code'));
            $email_code = trim((string) input('post.email_code'));

            $admin_email = (string) Db::name('member')->where('shop_admin_id', $admin_id)->value('email');
            if ($admin_email === $email) {
                return json(['status' => 0, 'mess' => '新邮箱与旧邮箱不能相同']);
            }

            $emailCodeModel = new EmailCode();
            if (
                $emailCodeModel->checkSmsCode($code, $admin_email, 11)['status'] !== 200
                || $emailCodeModel->checkSmsCode($email_code, $email, 8)['status'] !== 200
            ) {
                return json(['status' => 0, 'mess' => '验证码错误']);
            }
            unset($emailCodeModel);

            if (Db::name('member')->where('email', $email)->count() > 0) {
                return json(['status' => 0, 'mess' => '邮箱已存在']);
            }

            try {
                // 更新买家账户
                Db::name('member')->where('shop_admin_id', $admin_id)->update([
                    'email' => $email
                ]);

                return json(['status' => 1, 'mess' => '更换邮箱成功']);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => '更换邮箱失败']);
            }
        }

        // 是否完成商家认证
        $member     = Db::name('member')->where('shop_admin_id', $admin_id)->find();
        $shop_admin = Db::name('shop_admin')->where('id', $admin_id)->find();
        if ($member === null && (int) $shop_admin['user_id'] === 0) {
            return $this->fetch('power');
        }
        $messtime = Db::name('config')->where('ename', 'messtime')->value('value');
        $this->assign('admin_email', $member['email']);
        $this->assign('messtime', $messtime);

        return $this->fetch();
    }

    //修改邮箱
    // public function email(){
    //     $admin_id = session('shopadmin_id');
    //     if(request()->isPost()){
    //         if(input('post.email')){
    //             $email = input('post.email');
    //             $infos = Db::name('member')->where('email',$email)->find();
    //             if(!$infos){
    //                 $admin_email = Db::name('member')->where('shop_admin_id',$admin_id)->value('email');
    //                 if($admin_email != $email){
    //                     if(input('post.email_code')){
    //                         $code = input('post.code');
    //                         $email_code = input('post.email_code');
    //                         $emailCodeModel = new EmailCode();
    //                         $checkCode = $emailCodeModel->checkSmsCode($code,$admin_email,11);
    //                         $checkSmsCode = $emailCodeModel->checkSmsCode($email_code,$email,8);
    //                         if($checkCode['status'] == 200 && $checkSmsCode['status'] == 200){
    //                             // 启动事务
    //                             Db::startTrans();
    //                             try{
    //                                 //更新买家账户
    //                                 Db::name('member')->where('shop_admin_id',$admin_id)->update(['email'=>$email]);
    //                                 //更新进货平台账户
    //                                 Db::name('user')->where('shop_admin_id',$admin_id)->update(['email'=>$email]);
    //
    //                                 // 提交事务
    //                                 Db::commit();
    //                                 $value = array('status'=>1,'mess'=>'更换邮箱成功');
    //                             } catch (\Exception $e) {
    //                                 // 回滚事务
    //                                 Db::rollback();
    //                                 $value = array('status'=>0,'mess'=>'更换邮箱失败');
    //                             }
    //                         }else{
    //                             $value = array('status'=>0,'mess'=>'验证码错误');
    //                         }
    //                     }else{
    //                         $value = array('status'=>0, 'mess'=>'请填写邮箱验证码');
    //                     }
    //                 }else{
    //                     $value = array('status'=>0, 'mess'=>'新邮箱与旧邮箱不能相同');
    //                 }
    //             }else{
    //                 $value = array('status'=>0, 'mess'=>'邮箱已存在');
    //             }
    //         }else{
    //             $value = array('status'=>0, 'mess'=>'请填写正确的邮箱');
    //         }
    //         return json($value);
    //     }else{
    //         //是否完成商家认证
    //         $re = Db::name('member')->where('shop_admin_id',$admin_id)->find();
    //         $shop_admin = Db::name('shop_admin')->where('id',$admin_id)->find();
    //         if (empty($re) && !$shop_admin['user_id']){
    //             return $this->fetch('power');
    //         }
    //         $peizhi = Db::name('config')->where('ename','messtime')->field('value')->find();
    //         $this->assign('admin_email',$re['email']);
    //         $this->assign('messtime',$peizhi['value']);
    //         return $this->fetch();
    //     }
    // }

    /**
     * 修改密码
     * @return mixed|\think\response\Json
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function pwd()
    {
        $admin_id = session('shopadmin_id');
        if (request()->isPost()) {
            $validate = validate('ShopAdminPWD');
            if (!$validate->check(input('post.'))) {
                return json(['status' => 0, 'mess' => $validate->getError()]);
            }
            unset($validate);

            $shop_admin = Db::name('shop_admin')->where('id', $admin_id)->find();

            $checkSmsCode = (new SmsCode())->checkSmsCode(input('post.phonecode'), $shop_admin['phone'], 6);
            if ($checkSmsCode['status'] !== 1) {
                return json(['status' => 0, 'mess' => $checkSmsCode['mess']]);
            }
            unset($checkSmsCode);

            $password = trim((string) input('post.password'));
            if (md5($password) === $shop_admin['password']) {
                return json(['status' => 0, 'mess' => '新密码不能和旧密码相同']);
            }

            try {
                Db::name('shop_admin')->where('id', $admin_id)->update([
                    'password' => md5($password),
                ]);

                return json(['status' => 1, 'mess' => '修改密码成功']);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => '修改密码失败']);
            }
        }

        $shop_admin = Db::name('shop_admin')->where('id', $admin_id)->find();
        $messtime   = Db::name('config')->where('ename', 'messtime')->value('value');

        $this->assign('messtime', $messtime);
        $this->assign('shop_admin', $shop_admin);

        return $this->fetch();
    }

    //修改登录密码
    // public function pwd()
    // {
    //     $admin_id = session('shopadmin_id');
    //     if (request()->isPost()) {
    //         if (input('post.password')) {
    //             if (input('post.confirm_password')) {
    //                 $admin_info = Db::name('shop_admin')->where('id', $admin_id)->find();
    //
    //                 $code         = input('post.phonecode');
    //                 $smsCode      = new SmsCode();
    //                 $checkSmsCode = $smsCode->checkSmsCode($code, $admin_info['phone'], 6);
    //                 if ($checkSmsCode['status'] != 1) {
    //                     return json(['status' => 0, 'mess' => $checkSmsCode['mess']]);
    //                 }
    //
    //                 $old_password     = input('post.old_password');
    //                 $password         = input('post.password');
    //                 $confirm_password = input('post.confirm_password');
    //
    //                 if ($password == $old_password) {
    //                     $value = array('status' => 0, 'mess' => '新密码不能和旧密码相同');
    //
    //                     return json($value);
    //                 }
    //
    //                 if ($confirm_password != $password) {
    //                     $value = array('status' => 0, 'mess' => '确认密码不正确');
    //
    //                     return json($value);
    //                 }
    //
    //                 $count = Db::name('shop_admin')->update(array('password' => md5($password), 'id' => $admin_id));
    //                 if ($count > 0) {
    //                     $value = array('status' => 1, 'mess' => '修改登录密码成功');
    //                 } else {
    //                     $value = array('status' => 0, 'mess' => '修改登录密码失败');
    //                 }
    //             } else {
    //                 $value = array('status' => 0, 'mess' => '确认密码不能为空');
    //             }
    //         } else {
    //             $value = array('status' => 0, 'mess' => '新密码不能为空');
    //         }
    //
    //         return json($value);
    //     } else {
    //         $shop_phone = Db::name('shop_admin')->where('id', $admin_id)->value('phone');
    //         $peizhi     = Db::name('config')->where('ename', 'messtime')->field('value')->find();
    //         $this->assign('messtime', $peizhi['value']);
    //         $this->assign('account', $shop_phone);
    //
    //         return $this->fetch();
    //     }
    // }


    public function paypwd()
    {
        $admin_id = session('shopadmin_id');
        if (request()->isPost()) {
            $validate = validate('ShopAdminPayPWD');
            if (!$validate->check(input('post.'))) {
                return json(['status' => 0, 'mess' => $validate->getError()]);
            }
            unset($validate);
            $phone = Db::name('shop_admin')->where('id', $admin_id)->value('phone');

            $checkSmsCode = (new SmsCode())->checkSmsCode(input('post.phonecode'), $phone, 4);
            if ($checkSmsCode['status'] !== 1) {
                return json(['status' => 0, 'mess' => $checkSmsCode['mess']]);
            }
            unset($checkSmsCode);

            try {
                $paypwd = trim((string)input('post.paypwd'));
                Db::name('shop_admin')->update([
                    'id' => $admin_id, 'paypwd' => md5($paypwd)
                ]);
                return json(['status' => 1, 'mess' => '修改支付密码成功']);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => '修改支付密码失败']);
            }
        }
        $shop_admin = Db::name('shop_admin')->where('id', $admin_id)->find();
        $messtime   = Db::name('config')->where('ename', 'messtime')->value('value');

        $this->assign('messtime', $messtime);
        $this->assign('shop_admin', $shop_admin);

        return $this->fetch();
    }

    //更改支付密码
    // public function paypwd()
    // {
    //     if (request()->isPost()) {
    //         $admin_id = session('shopadmin_id');
    //         $phone    = Db::name('shop_admin')->where('id', $admin_id)->value('phone');
    //         if (input('post.phonecode')) {
    //             $code         = input('post.phonecode');
    //             $smsCode      = new SmsCode();
    //             $checkSmsCode = $smsCode->checkSmsCode($code, $phone, 4);
    //             if ($checkSmsCode['status'] == 1) {
    //                 $paypwd      = input('post.paypwd');
    //                 $confirm_pwd = input('post.confirm_pwd');
    //                 if (!$confirm_pwd || $confirm_pwd != $paypwd) {
    //                     $value = array('status' => 0, 'mess' => '确认密码不正确');
    //
    //                     return json($value);
    //                 }
    //                 // 启动事务
    //                 Db::startTrans();
    //                 try {
    //                     Db::name('shop_admin')->update(array('id' => $admin_id, 'paypwd' => md5($paypwd)));
    //                     // 提交事务
    //                     Db::commit();
    //                     $value = array('status' => 1, 'mess' => '设置支付密码成功');
    //                 } catch (\Exception $e) {
    //                     // 回滚事务
    //                     Db::rollback();
    //                     $value = array('status' => 0, 'mess' => '设置支付密码失败');
    //                 }
    //             } else {
    //                 $value = array('status' => 0, 'mess' => $checkSmsCode['mess']);
    //             }
    //         } else {
    //             $value = array('status' => 0, 'mess' => '请填写手机验证码');
    //         }
    //
    //         return json($value);
    //     }
    //     $admin_id = session('shopadmin_id');
    //     $phone    = Db::name('shop_admin')->where('id', $admin_id)->value('phone');
    //     $peizhi   = Db::name('config')->where('ename', 'messtime')->field('value')->find();
    //     $this->assign('messtime', $peizhi['value']);
    //     $this->assign('phone', $phone);
    //
    //     return $this->fetch();
    // }

}
