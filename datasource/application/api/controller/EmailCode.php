<?php

namespace app\api\controller;

use app\Service\LockService;
use think\Db;
use think\Controller;
use think\Request;
use app\api\controller\Common;
use app\common\model\EmailCode as EmailCodeModel;
use app\api\model\Member as MemberModel;

class EmailCode extends Common
{
    /**
     * 发送验证码
     * @param $email
     * @param $type ,1注册,2登录,3找回
     * @return \think\Response
     */
    public function send()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $data['phone'] = input('param.phone');
        $data['type'] = input('param.type');
        $data['email'] = input('param.email');

        $lock_key = 'email:send:' . $data['email'];
        LockService::checkLock($lock_key, 10);

        $validate = $this->validate($data, 'EmailCode.send');
        if ($validate !== true) {
            datamsg(400, lang($validate));
        }

        $emailCodeModel = new EmailCodeModel();
        $sendRes = $emailCodeModel->send($data['email'], $data['type']);

        datamsg($sendRes['status'], $sendRes['mess']);

    }

    /**
     * 邮箱验证码验证
     * @param $email
     * @param $email_code
     * @param $type ,1注册,2登录,3找回
     * @return void
     */
    public function checkSmsCode()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $emailCode = input('post.email_code');
        $email     = input('post.email');
        $type      = input('post.type') ?: 2;

        $result    = (new EmailCodeModel())->checkSmsCode($emailCode, $email, $type, false);
        datamsg($result['status'], $result['mess']);
    }

    public function sendCodeForUserInfo()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $user_id = $tokenRes['user_id'];
        $user = Db::name('member')->where('id', $user_id)->find();
        if ($user['email'] == '') {
            datamsg(400, '请先绑定邮箱');
        }
        $emailCodeModel = new EmailCodeModel();
        $sendRes = $emailCodeModel->send($user['email'], 3);

        datamsg($sendRes['status'], $sendRes['mess']);
    }

    // 第三方登录邮箱绑定
    public function bindEmail()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $data['id'] = $id = input('post.id/d', 0);
//        $data['user_name'] = $user_name = input('post.user_name', '', 'trim');
        $data['openid'] = $openid = input('post.openid', '', 'trim');
        $data['email_code'] = $emailCode = input('post.email_code', '', 'trim');
        $data['email'] = $email = input('post.email', '', 'trim');
        $validate = $this->validate($data, 'BindEmail');
        if ($validate !== true) {
            datamsg(400, $validate);
        }
        // 判断邮箱是否已存在
        if (Db::name('member')->where('email', $data['email'])->count() > 0) {
            datamsg('400', '该邮箱已存在');
        }
        $emailCodeModel = new EmailCodeModel();
        $result = $emailCodeModel->checkSmsCode($emailCode, $email, 13);
        if ($result['status'] != 200) {
            datamsg($result['status'], $result['mess']);
        }
        $member = Db::name('member')->where(['id' => $id, 'openid' => $openid])->find();
        if (!empty($member['email'])) {
            datamsg(400, '该账号已绑定邮箱，不用重新绑定');
        }
        Db::name('member')->where(['id' => $id])->update(['email' => $email]);
        $member['email'] = $email;

        $userInfo = Db::name('member')->where('id', $member['id'])->field('id,phone,appinfo_code,checked,shop_id,pid,is_cancel,user_name,recode,email,openid')->find();
        $userInfo['serviceShopId'] = 0;
        $userInfo['role_id'] = 0;
        $userInfo['identity'] = '';
        if ($userInfo && $userInfo['checked'] == 1 && $userInfo['is_cancel'] == 1) {
            $rxs = Db::name('member_token')->where('user_id', $userInfo['id'])->field('token')->find();
            if (empty($rxs)) {
                $token = settoken();
                Db::name('member_token')->insert(array('token' => $token, 'user_id' => $userInfo['id']));
                $userInfo['token'] = $token;
            } else {
                if (!$rxs['token']) {
                    $token = settoken();
                    Db::name('member_token')->where(['user_id' => $userInfo['id']])->update(['token' => $token]);
                    $userInfo['token'] = $token;
                } else {
                    $userInfo['token'] = $rxs['token'];
                }
            }
            $userInfo['role'] = get_user_role($userInfo['id']);
            if ($userInfo['pid'] > 0) {
                $shop = Db::name('member')->where('id', $userInfo['pid'])->find();
                $userInfo['serviceShopId'] = $shop['shop_id'];
            }
            //登录成功，更改用户的设备token
            if (isset($data['devicetoken']) && $data['devicetoken'] != $userInfo['appinfo_code']) {   //如果有新的设备token进来，记录此token值
                Db::name('member')->where('id', $userInfo['id'])->update(array('appinfo_code' => $data['devicetoken']));
            }
            if (isset($data['push_client_id'])) {
                Db::name('member')->where('id', $userInfo['id'])->update(array('last_login_ip' => getIP(), 'push_client_id' => $data['push_client_id']));
            }
            datamsg(200, '登录成功', $userInfo);
        } elseif ($userInfo && $userInfo['checked'] != 1) {
            datamsg(400, '账号已禁用');
        } elseif ($userInfo && $userInfo['is_cancel'] != 1) {
            datamsg(400, '账号已禁用');
        } else {
            datamsg(400, '账号密码错误');
        }
    }
}
