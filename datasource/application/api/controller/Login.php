<?php

namespace app\api\controller;

use app\api\model\Member as MemberModel;
use app\api\validate\Login as LoginValidate;
use app\common\model\EmailCode as EmailCodeModel;
use app\common\model\SmsCode as SmsCodeModel;
use app\Service\FacebookService;
use app\Service\GoogleService;
use app\Service\SmsVerifyService;
use app\Service\UserService;
use think\Db;
use think\Log;
use function app\internal\phoneNumberCreate;

class Login extends Common
{

    /**
     * 账号密码登录
     * @param $phone
     * @param $email
     * @param $password
     * @param $devicetoken
     * @param $type
     * @return void
     */
    public function login()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $data                   = input('post.');
        $newData['phone']       = $data['phone'];
        $newData['email']       = $data['email'];
        $newData['password']    = $data['password'];
        $newData['devicetoken'] = $data['devicetoken'];

        if ($data['type'] == 0) {
            $scene = 'Member.pwd_login';
        } else {
            $scene = 'Member.email_pwd_login';
        }
        $userModel = new MemberModel();
        $result    = $userModel->doLogin($data, $scene);

        if ($result['status'] == 200) {
            Db::name('log_login')->insert([
                'username' => $result['data']['user_name'],
                'user_id'  => $result['data']['id'],
                'ip'       => request()->ip(1),
                'status'   => 1,
                'type'     => 1,
                'addtime'  => time(),
                'desc'     => '买家登录成功',
            ]);
            datamsg(200, $result['mess'], $result['data']);
        } else {
            datamsg(400, $result['mess']);
        }
    }

    /**
     * 账号密码登录
     * @param $phone
     * @param $email
     * @param $password
     * @param $devicetoken
     * @param $type
     * @return void
     */
    public function accountLogin()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        // 参数验证
        $validate = new LoginValidate();
        if (!$validate->scene(LoginValidate::SCENE_ACCOUNT)->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $countryCode = input('post.country_code', '84', 'trim');
        $account     = trim(input('post.account'));
        $password    = trim(input('post.password'));

        $result = (function () use ($account, $password, $countryCode) {
            // 手机号登录
            if (is_numeric($account)) {
                try {
                    $phone = phoneNumberCreate($account, $countryCode);
                } catch (\Exception $e) {
                    datamsg(400, '手机号码格式错误');
                }
                return (new MemberModel())->doLogin([
                    'country_code' => $phone->countryCode(),
                    'phone'        => $phone->number(),
                    'password'     => $password,
                ], 'Member.phone_pwd_login');
            }
            // 邮箱登录
            return (new MemberModel())->doLogin([
                'email'    => $account,
                'password' => $password
            ], 'Member.email_pwd_login');
        })();

        if ((int)$result['status'] !== 200) {
            datamsg(400, $result['mess']);
        }

        Db::name('log_login')->insert([
            'username' => $result['data']['user_name'],
            'user_id'  => $result['data']['id'],
            'ip'       => request()->ip(1),
            'status'   => 1,
            'type'     => 1,
            'addtime'  => time(),
            'desc'     => '买家登录成功',
        ]);

        if (!$result['data']['auth_phone_country_code']) {
            $result['data']['auth_phone_country_code'] = "84";
        }

        datamsg(200, $result['mess'], $result['data']);
    }

    public function phoneCodeLogin()
    {
        $res = $this->checkToken(0);
        if ($res['status'] == 400) {
            datamsg(400, $res['mess']);
        }

        $validate = new LoginValidate();
        if (!$validate->scene(LoginValidate::SCENE_PHONE_CODE)->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }

        $countryCode = input('post.country_code', '84', 'trim');
        $phoneNumber = trim(input('post.phone'));
        $phoneCode   = trim(input('post.phone_code'));
        $client      = trim(input('post.client')) ?: null;
        $inviter     = (int)input('post.user_id');

        // 生成手机号
        try {
            $phone = phoneNumberCreate($phoneNumber, $countryCode);
        } catch (\Exception $e) {
            datamsg(400, '手机号码格式错误');
        }

        // 验证 手机验证码
        try {
            SmsVerifyService::instance(SmsVerifyService::TYPE_MEMBER_SMS_LOGIN)->checkCode($phone, $phoneCode);
        } catch (\Exception $e) {
            datamsg(400, '验证码错误');
        }

        Db::startTrans();
        try {
            $member = Db::name('member')->lock(true)->where('auth_phone_country_code', $phone->countryCode())->where('auth_phone', $phone->number())->find();
            if (!$member) {
                $member = Db::name('member')->lock(true)->where('auth_phone_country_code', '')->where('auth_phone', $phone->number())->find();
            }
            // 不存在生成账号
            if (!$member) {
                $res = (new MemberModel())->doRegister([
                    'country_code'            => '',
                    'phone'                   => '',
                    'user_name'               => 'M' . date('Ymd') . rand(1000, 9999),
                    'password'                => '',
                    'qrcodeurl'               => '',
                    'register_type'           => MemberModel::REGISTER_TYPE_PHONE_LOGIN,
                    'register_client'         => $client,
                    'regtime'                 => time(),
                    'email'                   => '',
                    'auth_phone_country_code' => $phone->countryCode(),
                    'auth_phone'              => $phone->number(),
                    'inviter'                 => $inviter,
                    'last_login_ip'           => getIP(),
                ], 'Member.phone_auto_register');


                if ($res['status'] == 200) {
                    Db::name('member')->where('auth_phone_country_code', $phone->countryCode())->where('auth_phone', $phone->number())->find();
                } else {
                    Db::rollback();
                    Log::notice($res['mess']);
                    datamsg(400, '登录失败');
                }
                // 首次登录注册 需要设置密码
                $shouldSetPassword = true;

            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            Log::notice($e->getTraceAsString());
            datamsg(400, '登录失败');
        }

        $result = (new MemberModel())->doLogin([
            'country_code' => $phone->countryCode(),
            'phone'        => $phone->number(),
        ], 'Member.phone_code_login');

        if ((int)$result['status'] !== 200) {
            datamsg(400, $result['mess']);
        }

        Db::name('log_login')->insert([
            'username' => $result['data']['user_name'],
            'user_id'  => $result['data']['id'],
            'ip'       => request()->ip(1),
            'status'   => 1,
            'type'     => 1,
            'addtime'  => time(),
            'desc'     => '买家登录成功',
        ]);

        if (!$result['data']['auth_phone_country_code']) {
            $result['data']['auth_phone_country_code'] = "84";
        }
        $result['data']['should_set_password'] = isset($shouldSetPassword) && $shouldSetPassword ? 1 : 0;

        datamsg(200, $result['mess'], $result['data']);
    }

    /**
     * 邮箱验证码登录
     * @param $email邮箱
     * @param $sms_code验证码
     * @return array|void
     */
    public function emailCodeLogin()
    {
        $res = $this->checkToken(0);
        if ($res['status'] == 400) {
            datamsg(400, $res['mess']);
        }
        $smsCode        = input('post.sms_code');
        $email          = input('post.email');
        $emailCodeModel = new EmailCodeModel();
        $checkSmsCode   = $emailCodeModel->checkSmsCode($smsCode, $email, 2);
        if ($checkSmsCode['status'] == 400) {
            datamsg(400, $checkSmsCode['mess']);
        }
        $userModel = new MemberModel();
        $userInfo  = $userModel->getUserInfoByEmail($email);
        if (empty($userInfo)) {
            // 不存在该手机号，创新账号
            datamsg(400, '该邮箱未注册');
        }
        // 登录
        $data['email'] = $email;
        $scene         = 'Member.email_code_login';
        $result        = $userModel->doLogin($data, $scene);
        if ($result['status'] == 200) {
            Db::name('log_login')->insert([
                'username' => $result['data']['user_name'],
                'user_id'  => $result['data']['id'],
                'ip'       => request()->ip(1),
                'status'   => 1,
                'type'     => 1,
                'addtime'  => time(),
                'desc'     => '买家登录成功',
            ]);
            datamsg(200, $result['mess'], $result['data']);
        } else {
            datamsg(400, $result['mess']);
        }
    }

    /**
     * 退出登录
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function logout()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        datamsg('200', '操作成功');
//        $userId = $tokenRes['user_id'];
//        $memberModel = new MemberModel();
//        $member = $memberModel->where('id',$userId)->find();
//        if(empty($member)){
//            datamsg('400','参数错误');
//        }
//        $token = settoken();
//        $res = Db::name('member_token')->where('user_id',$userId)->update(['token'=>$token]);
//        if($res){
//            datamsg('200','操作成功');
//        }else{
//            datamsg('400','操作失败');
//        }
    }

    //短信验证码登录
    public function smsLogin()
    {
        $res = $this->checkToken(0);
        if ($res['status'] == 400) {
            datamsg(400, $res['mess']);
        }

        $needSmsCode    = input('post.need_sms_code', 1);
        $oauth          = input('post.oauth');
        $smsCode        = input('post.sms_code');
        $phone          = input('post.phone');
        $openid         = input('post.openid');
        $userName       = input('post.nick_name');
        $headImgUrl     = input('post.iconurl');
        $sex            = input('post.uniongender');
        $unionid        = input('post.unionid');
        $devicetoken    = input('post.devicetoken', '');
        $registerClient = input('post.register_client');
        if ($needSmsCode == 1) {
            $smsCodeModel = new SmsCodeModel();
            $checkSmsCode = $smsCodeModel->checkSmsCode($smsCode, $phone, 2);
            if ($checkSmsCode['status'] == 400) {
                datamsg(400, $checkSmsCode['mess']);
            }
        }
        $userModel = new MemberModel();
        $userInfo  = $userModel->getUserInfoByPhone($phone);
        if (empty($userInfo)) {
            // 不存在该手机号，创新账号
            if (isset($oauth) && $oauth == 'weixin_app') {
                $insertData = array(
                    'phone'           => $phone,
                    'app_openid'      => $openid,
                    'user_name'       => $userName,
                    'headimgurl'      => $headImgUrl,
                    'sex'             => $sex,
                    'unionid'         => $unionid,
                    'devicetoken'     => $devicetoken,
                    'register_type'   => 3,
                    'register_client' => $registerClient,
                );
                $scene      = 'Member.weixin_app_register';
            } elseif (isset($oauth) && $oauth == 'weixin_mp') {
                $insertData = array(
                    'phone'           => $phone,
                    'openid'          => $openid,
                    'user_name'       => $userName,
                    'headimgurl'      => $headImgUrl,
                    'sex'             => intval($sex),
                    'unionid'         => $unionid,
                    'register_type'   => 3,
                    'register_client' => 'mp_wechat',
                );
                $scene      = 'Member.weixin_mp_register';
            } else {
                $insertData = array(
                    'phone'           => $phone,
                    'user_name'       => get_random_string(10),
                    'devicetoken'     => $devicetoken,
                    'register_client' => $registerClient,
                    'register_type'   => 2,
                );
                $scene      = 'Member.sms_login';
            }

            $register = $userModel->doRegister($insertData, $scene);
            if ($register['status'] == 400) {
                datamsg(400, $register['mess']);
            }
        } else {
            // 手机号存在，绑定手机号
            if (isset($oauth) && $oauth == 'weixin_app') {
                $bindPhone = $userModel->save(['app_openid' => $openid], ['phone' => $phone]);
                if (!$bindPhone) {
                    datamsg(400, '绑定手机号失败');
                }
            } elseif (isset($oauth) && $oauth == 'weixin_mp') {
                $bindPhone = $userModel->save(['openid' => $openid], ['phone' => $phone]);
                if (!$bindPhone) {
                    datamsg(400, '绑定手机号失败');
                }
            }
        }

        // 登录
        if (isset($oauth) && $oauth == 'weixin_app') {
            $data['app_openid'] = $openid;
            $scene              = 'Member.weixin_app_login';
        } elseif (isset($oauth) && $oauth == 'weixin_mp') {
            $data['openid'] = $openid;
            $scene          = 'Member.weixin_mp_login';
        } else {
            $data['phone'] = $phone;
            $scene         = 'Member.sms_login';
        }
        $data['devicetoken'] = $devicetoken;
        $result              = $userModel->doLogin($data, $scene);

        if ($result['status'] == 200) {
            datamsg(200, $result['mess'], $result['data']);
        } else {
            datamsg(400, $result['mess']);
        }
    }

    /**
     * 是否开启第三方登陆
     * @return void
     */
    public function openThirdLogin()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $open         = get_config_value('thirdlogin');
        $isOpen       = $open == 1 ? true : false;
        $data['open'] = $isOpen;
        $clientId     = '45989886563-ql253bh0t1u3k2nr623f9nq92jovrkip.apps.googleusercontent.com';
        if ($_SERVER['HTTP_HOST'] == 'www.muamau.com') {
            $redirectUri = urlencode('https://m.muamau.com/pagesB/login/login?type=1');
        } else {
            $redirectUri = urlencode('https://m.muamau.com/pagesB/login/login?type=1');
        }
        $scope                    = 'profile email';
        $data['googleLoginUrl']   = "https://accounts.google.com/o/oauth2/v2/auth?client_id={$clientId}&redirect_uri={$redirectUri}&response_type=code&scope={$scope}";
        $data['facebookLoginUrl'] = "";
        datamsg(200, '获取第三方登录信息', $data);
    }

    public function doThirdLogin()
    {
        $url = 'https://www.googleapis.com/oauth2/v4/token';
//        $url = 'https://oauth2.googleapis.com/token';
        $code = input('post.code');
        if (!$code) {
            datamsg(400, '参数错误');
        }
        $data['code']          = $code;
        $data['client_id']     = '45989886563-ql253bh0t1u3k2nr623f9nq92jovrkip.apps.googleusercontent.com';
        $data['client_secret'] = $code;
        if ($_SERVER['HTTP_HOST'] == 'www.muamau.com') {
            $data['redirect_uri'] = urlencode('https://m.muamau.com/pagesB/login/login?type=1');
        } else {
            $data['redirect_uri'] = urlencode('https://m.muamau.com/pagesB/login/login?type=1');
        }
        $data['grant_type']     = 'authorization_code';
        $header['Content-Type'] = 'application/x-www-form-urlencoded';
        $res                    = https_request($url, $data, $header);
        datamsg(200, '获取第三方登录信息', $res);
    }

    //处理第三方登录
    public function thirdLogin()
    {
        // 验证api_token
        $res = $this->checkToken(0);
        if ($res['status'] == 400) {
            datamsg(400, $res['mess']);
        }

        $data['oauth']       = input('post.oauth');
        $data['openid']      = $data['app_openid'] = input('post.openid');
        $data['user_name']   = input('post.nick_name');
        $data['unionid']     = input('post.unionid');
        $data['sex']         = input('post.uniongender');
        $data['headimgurl']  = input('post.iconurl');
        $data['inviter']     = input('post.inviter', 0);
        $data['devicetoken'] = input('post.devicetoken');

        if (empty($data['oauth'])) {
            datamsg(400, '缺少oauth类型参数');
        }
        switch ($data['oauth']) {
            case 'weixin_mp':
                $scene = 'Member.weixin_mp_login';
                break;
            case 'weixin_app':
                $scene = 'Member.weixin_app_login';
                break;
            default:
                $scene = 'Member.weixin_mp_login';
        }
        $userModel = new MemberModel();
        $login     = $userModel->doLogin($data, $scene);
        datamsg($login['status'], $login['mess'], $login['data']);

    }


//    public function getAccessToken(){
//        $url = "https://api.weixin.qq.com/cgi-bin/token?grant_type=client_credential&appid=wx3a697e9630da7dbd&secret=eb446b0ae21c893dc2cc0e474447fbcf";
//        $token = https_request($url);
//        return $token['access_token'];
//    }

//    public function getWxUserInfo(){
//        $tokenUrl = "https://api.weixin.qq.com/cgi-bin/token?grant_type=client_credential&appid=wx3a697e9630da7dbd&secret=eb446b0ae21c893dc2cc0e474447fbcf";
//        // $tokenUrl = "https://api.weixin.qq.com/cgi-bin/token?grant_type=client_credential&appid=wxdc0a2e3f8fa61d0f&secret=623311f72bb5f062400409ac56a12118";
//        $token = https_request($tokenUrl);
//        $token = json_decode($token,true);
//        // dump($token);die;
//        $userInfoUrl = "https://api.weixin.qq.com/cgi-bin/user/info?access_token=".$token['access_token']."&openid=oQeeE52lAwlHniHJ437sOoTf3V-o&lang=zh_CN";
//        $userInfo = https_request($userInfoUrl);
//        return $userInfo;
//    }

    // public function getWechatMiniProgramOpenid() {
    //     $res = $this->checkToken(0);
    //     if ($res['status'] == 400) {
    //         return json($res);
    //     }
    //     $code = input('post.code');
    //     $url = "https://api.weixin.qq.com/sns/jscode2session?appid=" . $this->wechatConfig['app_id'] . "&secret=" . $this->wechatConfig['secret'] . "&js_code=" . $code . "&grant_type=authorization_code";
    //     $result_json = https_request($url);
    //     $result = json_decode($result_json, true);
    //     if (empty($result['openid']) || empty($result['session_key'])) {
    //         datamsg(400,'微信授权失败', $result);
    //     }
    //     $data = array('openid' => $result['openid'], 'session_key' => $result['session_key'], 'unionid' => $result['unionid']);
    //     datamsg(200, '微信授权成功', $data);
    // }


    /***
     * 增加注册用户手机信息
     */
    public function addMemberMobile()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }
        $data            = [];
        $data['user_id'] = $userId;
        $testdata        = Db::name('member_extends')->where('user_id', $data['user_id'])->find();
        if (empty($testdata)) {
            $data['brand']    = input('post.brand');
            $data['model']    = input('post.model');
            $data['version']  = input('post.version');
            $data['system']   = input('post.system');
            $data['platform'] = input('post.platform');
            $data['created']  = date('Y-m-d H:i:s', time());
            Db::name('member_extends')->insert($data);
        }
        $value = array('status' => 200, 'mess' => '操作成功', 'data' => []);

        return json($value);
    }

    // //获取微信登录绑定的手机号码
    // public function getUserPhone(){
    //     $res = $this->checkToken(0);
    //     if ($res['status'] == 400) {
    //         return json($res);
    //     }
    //     $weChatApp = Factory::miniProgram($this->wechatConfig);
    //     $sessionKey = input('post.sessionKey');
    //     $encryptedData = input('post.encryptedData');
    //     $iv = input('post.iv');
    //     $data = $weChatApp->encryptor->decryptData($sessionKey, $iv, $encryptedData);
    //     if (empty($data['phoneNumber'])) {
    //         datamsg(400,'获取手机号失败');
    //     }else{
    //         datamsg(200,'获取手机号成功',array('phone'=>$data['phoneNumber']));
    //     }
    // }

    public function loginConfig()
    {
        $backUrl       = input('post.url');
        $googleService = new GoogleService($backUrl);
        $url           = $googleService->getAuthUrl();
        datamsg(200, 'success', ['google_auth_url' => $url]);
    }

    public function getGoogleAuthUrl()
    {
        $backUrl       = input('post.url');
        $backUrl       = explode('?', $backUrl)[0];
        $googleService = new GoogleService($backUrl);
        $url           = $googleService->getAuthUrl();
        datamsg(200, 'success', $url);
    }


    /**
     * @deprecated 以弃 请使用 thirdAuth
     */
    public function googleAuth()
    {
        $code          = input('post.code');
        $googleService = new GoogleService();
        $userInfo      = $googleService->getUserInfo($code);
        $userModel     = new MemberModel();
        $email         = $userInfo['email'];
        $user          = $userModel->getUserInfoByEmail($email);
        $data          = input('post.');
        if ($user == null) {
            //注册
            $insertData = array(
                'country_code'    => $data['country_code'],
                //                'phone' => '',
                'user_name'       => $userInfo['name'],
                'password'        => 'ARYIypB3x7MRVTZaisaHNQDCjEuU9ZMj',
                'qrcodeurl'       => '',
                'register_type'   => MemberModel::REGISTER_TYPE_EMAIL,
                'register_client' => $data['register_client'],
                'regtime'         => time(),
                'email'           => $email,
                //                'type'  => $data['type'],
                'inviter'         => $data['user_id'] ? $data['user_id'] : 0,
                'last_login_ip'   => getIP(),
            );
            $result     = $userModel->doRegister($insertData);
            if (isset($result['status']) && $result['status'] != 200) {
                datamsg(400, $result['mess']);
            }
        }
        $scene = 'Member.email_code_login';
        $login = $userModel->doLogin([
            'email' => $email,
        ], $scene);
        datamsg($login['status'], $login['mess'], $login['data']);
    }

    public function getFacebookAuthUrl()
    {
        $backUrl         = input('post.url');
        $backUrl         = explode('?', $backUrl)[0];
        $facebookService = new FacebookService($backUrl);
        $url             = $facebookService->getAuthUrl();
        datamsg(200, 'success', $url);
    }

    /**
     * @deprecated 以弃 请使用 thirdAuth
     */
    public function facebookAuth()
    {
        $code            = input('post.code');
        $facebookService = new FacebookService();
        $userInfo        = $facebookService->getUserInfo($code);

        $userModel = new MemberModel();
        $email     = $userInfo['email'];
        $user      = $userModel->getUserInfoByEmail($email);
        $data      = input('post.');
        if ($user == null) {
            //注册
            $insertData = array(
                'country_code'    => $data['country_code'],
                'user_name'       => $userInfo['name'],
                'password'        => 'ARYIypB3x7MRVTZaisaHNQDCjEuU9ZMj',
                'qrcodeurl'       => '',
                'register_type'   => MemberModel::REGISTER_TYPE_EMAIL,
                'register_client' => $data['register_client'],
                'regtime'         => time(),
                'email'           => $email,
                'inviter'         => $data['user_id'] ? $data['user_id'] : 0,
                'last_login_ip'   => getIP(),
            );
            $result     = $userModel->doRegister($insertData);
            if (isset($result['status']) && $result['status'] != 200) {
                datamsg(400, $result['mess']);
            }
        }
        $scene = 'Member.email_code_login';
        $login = $userModel->doLogin([
            'email' => $email,
        ], $scene);
        datamsg($login['status'], $login['mess'], $login['data']);
    }

    public function thirdAuth()
    {
        $code          = input('post.code');
        $url           = explode('?', input('post.url'))[0];
        $third_account = input('post.third_account');
        $data          = input('post.');

        $userInfo = UserService::getThirdPartyUserInfo($third_account, $code, $url, $data);
        $res      = UserService::processLogin($userInfo, $data, 'thirdAuth');
        datamsg($res['status'], $res['mess'], $res['data']);
    }

    public function thirdAuthByApp()
    {
        $id_token      = input('post.identityToken');
        $third_account = input('post.third_account');
        $data          = input('post.');

        if ($third_account == 'apple') {
            $userInfo = UserService::getThirdPartyUserInfo($third_account, $id_token, null, $data);
        } else {
            $userInfo = UserService::getThirdPartyUserInfo($third_account, null, null, $data);
        }

        $res = UserService::processLogin($userInfo, $data, 'thirdAuthByApp');
        datamsg($res['status'], $res['mess'], $res['data']);
    }

    //生成二维码图片，活动那边注册传过来的
    public function makeQrcode()
    {
        log::info("makeQrcode:" . input());
        $userId = input('userId', 0);
        $recode = input('recode', '');
        if (empty($userId) || empty($recode)) {
            log::info("makeQrcode的参数不能为空" . input());
            return false;
        }
        Vendor('phpqrcode.phpqrcode');
        //生成二维码图片
        $object = new \QRcode();
        $imgrq  = date('Ymd', time());
        if (!is_dir("./uploads/memberqrcode/" . $imgrq)) {
            mkdir("./uploads/memberqrcode/" . $imgrq);
        }
        $weburl      = Db::name('config')->where('ca_id', 5)->where('ename', 'weburl')->field('value')->find();
        $url         = $weburl['value'] . "/index/mobile/index.html?member_recode=" . $recode;
        $imgfilepath = "./uploads/memberqrcode/" . $imgrq . "/qrcode_" . $userId . ".jpg";
        $object->png($url, $imgfilepath, 'L', 10, 2);
        $imgurlfile = "uploads/memberqrcode/" . $imgrq . "/qrcode_" . $userId . ".jpg";
        Db::name('member')->update(array('qrcodeurl' => $imgurlfile, 'headimgurl' => url_format(''), 'id' => $userId));
        return $imgurlfile;
    }
}
