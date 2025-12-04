<?php

namespace app\Service;

use app\api\model\Member as MemberModel;
use think\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\Exception;
use think\exception\DbException;
use think\exception\PDOException;
use function app\internal\phoneNumberCreate;

class UserService
{
    public static function getThirdPartyUserInfo($third_account, $code = null, $url = null, $data)
    {
        $userInfo = [];

        switch ($third_account) {
            case 'google':
                $service = new GoogleService($url);
                if ($code) {
                    $userInfo = $service->getUserInfo($code);
                } else {
                    $userInfo = [
                        'email'   => $data['email'],
                        'name'    => $data['nickName'],
                        'picture' => $data['avatarUrl'],
                        'id'      => $data['openid'],
                    ];
                }
                break;

            case 'facebook':
                $service = new FacebookService($url);
                if ($code) {
                    $accessToken = $service->getAccessToken($code);
                    if (!$accessToken) {
                        datamsg(400, 'Failed to get access token');
                    }
                    $userInfo = $service->getUserInfo($accessToken);
                } else {
                    $userInfo = [
                        'email'   => $data['email'],
                        'name'    => $data['nickName'],
                        'picture' => $data['avatarUrl'],
                        'id'      => $data['openid'],
                    ];
                }
                break;

            case 'apple':
                if ($code) {
                    $appleService = new AppleService();
                    $userInfo = $appleService->verifyIdToken($code);
                } else {
                    $userInfo = [
                        'email'   => $data['email'],
                        'name'    => $data['nickName']['familyName'] . ' ' . $data['nickName']['giveName'],
                        'picture' => '',
                        'id'      => $data['openid'],
                    ];
                }
                break;

            default:
                datamsg(400, 'Third-party login failed');
        }
        if ($userInfo['name'] == ''){
            $userInfo['name'] = 'M'.date('Ymd').rand(1000, 9999);
        }
        return $userInfo;
    }

    public static function processLogin($userInfo, $data, $source = '')
    {
        $userModel = new MemberModel();
        $email     = $userInfo['email'];
        $openid    = $userInfo['id'];
        $scene     = 'Member.email_code_login';
        $user      = null;
        //先用邮箱获取用户，如果没有再用openid获取用户
        if ($email != null) {
            $user      = $userModel->getUserInfoByEmail($email);
            $loginData = [
                'email'          => $email,
                'devicetoken'    => isset($data['devicetoken']) ? $data['devicetoken'] : null,
                'push_client_id' => isset($data['push_client_id']) ? $data['push_client_id'] : null,
            ];
        }

        if ($user == null) {
            $loginData = [
                'openid'         => $openid,
                'devicetoken'    => isset($data['devicetoken']) ? $data['devicetoken'] : null,
                'push_client_id' => isset($data['push_client_id']) ? $data['push_client_id'] : null,
            ];
            $scene     = 'Member.openid_login';
            $user      = $userModel->getUserInfoByOpenid($openid);
        }
        $register_type = MemberModel::REGISTER_TYPE_EMAIL;
        $third_account = input('post.third_account');
        if ($third_account == 'google') {
            $register_type = MemberModel::REGISTER_TYPE_GOOGLE;
        } else if ($third_account == 'facebook') {
            $register_type = MemberModel::REGISTER_TYPE_FACEBOOK;
        } else if ($third_account == 'apple') {
            $register_type = MemberModel::REGISTER_TYPE_APPLE;
        }

        if ($userInfo['name'] == ''){
            $userInfo['name'] = 'M'.date('Ymd').rand(1000, 9999);
        }

        $is_register = 0;

        if ($user == null) {
            // Register new user
            $insertData = [
                'country_code'    => $data['country_code'],
                'user_name'       => $userInfo['name'],
                'password'        => 'ARYIypB3x7MRVTZaisaHNQDCjEuU9ZMj',
                'qrcodeurl'       => '',
                'register_type'   => $register_type,
                'register_client' => $data['register_client'],
                'regtime'         => time(),
                'email'           => $email ?: null,
                'inviter'         => $data['user_id'] ? $data['user_id'] : 0,
                'last_login_ip'   => getIP(),
                'openid'          => $openid,
                'headimgurl'      => $userInfo['picture'],
            ];
            $result     = $userModel->doRegister($insertData);
            if (isset($result['status']) && $result['status'] != 200) {
                datamsg(400, $result['mess']);
            }

            $is_register = 1;
        }

        $login = $userModel->doLogin($loginData, $scene, $source);
        $login['data']['is_register'] = $is_register;

        return $login;
    }

    public static function isPhoneVerified($user_id)
    {
        $auth_phone = Db::name('member')->where('id', $user_id)->value('auth_phone');
        return !($auth_phone == '');
    }

    /**
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws PDOException
     * @throws Exception
     * @throws \Exception
     */
    public static function bindPhone($user_id, $phone)
    {
        $phone = phoneNumberCreate($phone)->number();

        $member = Db::name('member')->where('auth_phone', $phone)->find();
        if ($member != null){
            datamsg(400, '该手机号已被绑定');
        }
        Db::name('member')->where('id', $user_id)->update(['auth_phone' => $phone]);
    }
}
