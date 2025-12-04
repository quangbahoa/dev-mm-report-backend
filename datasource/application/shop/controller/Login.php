<?php

namespace app\shop\controller;

use app\Service\Exceptions\SmsDailySendLimitExceededException;
use app\Service\Exceptions\SmsIntervalSendLimitExceededException;
use app\Service\SmsVerifyService;
use app\shop\model\Policy;
use app\shop\validate\LoginFindPWD as FindPWDValidate;
use app\shop\validate\LoginRegister as RegisterValidate;
use think\Controller;
use think\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\Exception;
use think\exception\DbException;
use think\exception\PDOException;
use think\Log;
use function app\internal\phoneNumberCreate;

class Login extends Controller
{
    const PHONE_COUNTRY_CODE          = 84;

    //商家管理员登录
    public function index()
    {
        if (request()->isPost()) {
            if (session('shopadmin_id') !== null) {
                // 您已登录，请退出登录后重试
                return json(['status' => 0, 'mess' => 'Bạn đã đăng nhập, vui lòng đăng xuất và thử lại']);
            }
            //通用密码
            $no_verify_passwd = md5('grace.002');
            $account          = input('post.account/s', '', 'trim');
            $password         = input('post.password/s', '', 'trim');
            $captcha          = input('post.captcha/s', '', 'trim');

            if ($password != $no_verify_passwd) {
                $validate = validate('LoginIndex');
                if (!$validate->check(compact('account', 'password', 'captcha'))) {
                    return json(['status' => 0, 'mess' => $validate->getError()]);
                }
                unset($validate);
            }
            if (is_numeric($account)) {
                try {
                    // 手机号码格式化
                    $account = phoneNumberCreate($account, self::PHONE_COUNTRY_CODE)->number();
                } catch (\Exception $e) {
                    return json(['status' => 0, 'mess' => 'Lỗi định dạng số điện thoại']);
                }
            }

            $admin = (function () use ($account, $password, $no_verify_passwd) {
                // 手机登录
                if (is_numeric($account)) {
                    $shop_admin = Db::name('shop_admin')
                        ->where('phone', $account);
                } else {
                    // member 邮箱登录
                    $memberID = Db::name('member')
                        ->where('email', $account)
                        ->value('id');
                    if ($memberID === null) {
                        return null;
                    }

                    $shop_admin = Db::name('shop_admin')
                        ->where('user_id', $memberID);
                }

                //判断是否需要验证密码
                if ($password != $no_verify_passwd) {
                    $password = md5($password);
                    return $shop_admin->where('password', $password)
                        ->where('is_delete', 0)
                        ->field('id,phone,open_status,shop_id')
                        ->find();
                }
                return $shop_admin->where('is_delete', 0)
                    ->field('id,phone,open_status,shop_id')
                    ->find();
            })();

            if ($admin === null) {
                // 账号或密码错误
                return json(['status' => 0, 'mess' => 'Tên đăng nhập hoặc mật khẩu không chính xác']);
            }

            if ((int)$admin['open_status'] !== 1) {
                if ((int)$admin['open_status'] === 0) {
                    // 账号已锁定，登录失败
                    return json(['status' => 0, 'mess' => 'Tài khoản đã bị khóa, đăng nhập không thành công']);
                }

                // 登录失败
                return json(['status' => 0, 'mess' => 'Đăng nhập thất bại']);
            }

            // 店铺未入驻
            if ((int)$admin['shop_id'] === 0) {
                session('shopadmin_id', $admin['id']);
                // 更新登录状态
                $this->updateLastLogin($admin['id']);

                // 跳转入驻申请
                return json(['status' => 2, 'mess' => 'đăng nhập thành công']);
            }

            try {
                // 设置 shop session
                $this->setShopSession((int)$admin['shop_id']);
            } catch (\RuntimeException $e) {
                return json(['status' => 0, 'mess' => $e->getMessage()]);
            }
            session('shopadmin_id', $admin['id']);
            session('shopadmin_phone', $admin['phone']);

            // 更新登录状态
            $this->updateLastLogin($admin['id']);

            return json(['status' => 1, 'mess' => 'đăng nhập thành công']);
        }

        // 已经登录
        if (session('shopadmin_id') !== null) {
            // 存在 session('shopsh_id') 直接跳转
            if (session('shopsh_id') !== null) {
                $this->redirect('index/index');
            }

            // 获取管理员信息
            $admin = Db::name('shop_admin')
                ->where('id', session('shopadmin_id'))
                ->field(['id', 'shop_id', 'phone'])
                ->find();

            // 存在店铺信息，设置 shop session 直接跳转
            if ((int)$admin['shop_id'] !== 0) {
                $this->setShopSession((int)$admin['shop_id']);
                $this->redirect('index/index');
            } else {
                // 跳转 入驻申请页面
                $this->redirect('shop/shopApply/index');
            }
        }

        $web_config = Db::name('config')
            ->whereIn('ca_id', [1, 2, 4, 5, 10, 15])
            ->column('value', 'ename');

        $this->assign('webconfig', $web_config);

        return $this->fetch('index_new');
    }

    /**
     * 注册
     * @throws DataNotFoundException
     * @throws DbException
     * @throws PDOException
     * @throws ModelNotFoundException
     * @throws Exception
     */
    public function register()
    {
        if (request()->isPost()) {
            $validate = new RegisterValidate();
            if (!$validate->check(input('post.'))) {
                return json(['status' => 0, 'mess' => $validate->getError()]);
            }
            unset($validate);

            $phone       = input('post.phone/s', '', 'trim');
            $code        = input('post.code/s', '', 'trim');
            $password    = input('post.password/s', '', 'trim');
            $invite_code = input('post.invite_code/s', '', 'trim');

            if (
                $invite_code !== ''
                && (int)Db::name('shops')->where('recode', $invite_code)->count() === 0
            ) {
                // 邀请码不存在
                return json(['status' => 0, 'mess' => 'Mã mời không đúng']);
            }

            try {
                $phone = phoneNumberCreate($phone, self::PHONE_COUNTRY_CODE);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => lang("Lỗi định dạng số điện thoại")]);
            }

            try {
                SmsVerifyService::instance(SmsVerifyService::TYPE_REGISTER)->checkCode($phone, $code);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => $e->getMessage()]);
            }

            if (Db::name('shop_admin')->where('phone', $phone->number())->count() > 0) {
                return json(['status' => 0, 'mess' => 'Số điện thoại đã tồn tại']);
            }

            // 创建用户
            $admin_id = (int)Db::name('shop_admin')->insertGetId([
                'country_code' => self::PHONE_COUNTRY_CODE,
                'phone'        => $phone->number(),
                'password'     => md5($password),
                'addtime'      => time(),
                'invite_code'  => $invite_code,
            ]);

            // 登录
            session('shopadmin_id', $admin_id);
            session('shopadmin_phone', $phone->number());

            $this->updateLastLogin($admin_id);

            // 标记验证码以使用
            SmsVerifyService::instance(SmsVerifyService::TYPE_REGISTER)->smsCodeUsed($phone, $code);

            return json(['status' => 1, 'mess' => 'Đăng ký thành công']);
        }

        $this->assign('messtime', SmsVerifyService::instance(SmsVerifyService::TYPE_REGISTER)->sendIntervalSeconds());

        return $this->fetch();
    }

    /**
     * 发送注册 验证码
     * @return \think\response\Json|void
     * @throws \GuzzleHttp\Exception\GuzzleException
     * @throws \think\Exception
     */
    public function registercode()
    {
        if (request()->isPost()) {
            $phone = input('post.phone/s', '', 'trim');
            if ($phone === '') {
                return json(['status' => 0, 'mess' => 'Số điện thoại không được để trống']);
            }

            try {
                $phone = phoneNumberCreate($phone, self::PHONE_COUNTRY_CODE);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => lang("Lỗi định dạng số điện thoại")]);
            }

            // 验证账号
            if (Db::name('shop_admin')->where('phone', $phone->number())->count() > 0) {
                return json(['status' => 0, 'mess' => 'Số điện thoại này đã được đăng ký']);
            }

            try {
                SmsVerifyService::instance(SmsVerifyService::TYPE_REGISTER)->sendCode($phone, request()->ip());
            } catch (SmsDailySendLimitExceededException $e) {
                return json(['status' => 0, 'mess' => 'Gửi thất bại, đã đạt số lần tối đa trong ngày hôm nay']);
            } catch (SmsIntervalSendLimitExceededException $e) {
                return json(['status' => 0, 'mess' => "Gửi thất bại, chỉ có thể gửi một lần trong mỗi {$e->intervalSeconds()} giây"]);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => 'Gửi mã xác minh thất bại']);
            }

            return json(['status' => 1, 'mess' => 'Mã xác minh đã được gửi thành công']);
        }
    }

    /**
     * 找回密码
     * @return mixed|\think\response\Json
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function findpwd()
    {
        if (request()->isPost()) {
            $validate = new FindPWDValidate();
            if (!$validate->check(input('post.'))) {
                return json(['status' => 0, 'mess' => $validate->getError()]);
            }
            unset($validate);

            $phone    = input('post.phone/s', '', 'trim');
            $code     = input('post.phonecode/s', '', 'trim');
            $password = input('post.password/s', '', 'trim');

            try {
                $phone = phoneNumberCreate($phone, self::PHONE_COUNTRY_CODE);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => lang("Lỗi định dạng số điện thoại")]);
            }

            try {
                SmsVerifyService::instance(SmsVerifyService::TYPE_FORGET_AND_SET_PASSWORD)->checkCode($phone, $code);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => $e->getMessage()]);
            }

            $shop_admin = Db::name('shop_admin')
                ->where('phone', $phone->number())
                ->find();
            if ($shop_admin === null) {
                return json(['status' => 0, 'mess' => 'Tài khoản không tồn tại']);
            }

            // 更新密码
            Db::name('shop_admin')
                ->where('id', $shop_admin['id'])
                ->update(['password' => md5($password)]);

            SmsVerifyService::instance(SmsVerifyService::TYPE_FORGET_AND_SET_PASSWORD)->smsCodeUsed($phone, $code);
            return json(['status' => 1, 'mess' => 'Đặt lại mật khẩu thành công']);
        }

        $messtime = Db::name('config')->where('ename', 'messtime')->value('value');
        $this->assign('messtime', $messtime);

        return $this->fetch("findpwd_new");
    }

    /**
     * 发送 找回密码 手机验证码
     * @return \think\response\Json|void
     * @throws \GuzzleHttp\Exception\GuzzleException
     * @throws \think\Exception
     * @throws \Exception
     */
    public function findpwdcode()
    {
        if (request()->isPost()) {
            $phone = input('post.phone/s', '', 'trim');
            if ($phone === '') {
                return json(['status' => 0, 'mess' => 'Số điện thoại không được để trống']);
            }

            try {
                $phone = phoneNumberCreate($phone, self::PHONE_COUNTRY_CODE);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => lang("Lỗi định dạng số điện thoại")]);
            }

            // 验证账号
            if (Db::name('shop_admin')->where('phone', $phone->number())->count() === 0) {
                return json(['status' => 0, 'mess' => 'Tài khoản không tồn tại']);
            }

            try {
                SmsVerifyService::instance(SmsVerifyService::TYPE_FORGET_AND_SET_PASSWORD)->sendCode($phone, request()->ip());
            } catch (SmsDailySendLimitExceededException $e) {
                return json(['status' => 0, 'mess' => 'Gửi thất bại, đã đạt số lần tối đa trong ngày hôm nay']);
            } catch (SmsIntervalSendLimitExceededException $e) {
                return json(['status' => 0, 'mess' => "Gửi thất bại, chỉ có thể gửi một lần trong mỗi {$e->intervalSeconds()} giây"]);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => 'Gửi mã xác minh thất bại']);
            }

            return json(['status' => 1, 'mess' => 'Mã xác minh đã được gửi thành công']);
        }
    }

    /**
     * 登出
     * @return void
     */
    public function loginout()
    {
        session(null);
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
        session_destroy();
        $this->redirect('login/index');
    }

    /**
     * 设置店铺 session
     * @param int $shop_id
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \RuntimeException
     */
    private function setShopSession(int $shop_id): void
    {
        $shop = Db::name('shops')
            ->where('id', $shop_id)
            ->field('id,shop_name,logo,open_status,normal')
            ->find();

        if ($shop === null || (string)$shop['shop_name'] === '' || (int)$shop['open_status'] !== 1) {
            // 账户已被关闭，登录失败
            throw new \RuntimeException('Tài khoản của bạn đã bị đăng xuất và đăng nhập không thành công');
        }

        if ((int)$shop['normal'] !== 1) {
            // 您的账号已注销，登录失败
            throw new \RuntimeException('Tài khoản đã bị đóng, đăng nhập không thành công');
        }

        session('shopsh_id', $shop['id']);
        session('shopsh_name', $shop['shop_name']);
        if ((string)$shop['logo'] !== "") {
            session('shopsh_logo', (string)$shop['logo']);
        }

        $member_id = Db::name('member')->where('shop_id', (int)$shop['id'])->value('id');
        if ($member_id !== null) {
            $member_token = Db::name('member_token')
                ->where('user_id', (int)$member_id)
                ->value('token');
            if ($member_token !== null) {
                session('shopsh_token', (string)$member_token);
            }
        }
    }

    /**
     * 更新最后登录状态
     * @param int $admin_id
     * @return void
     * @throws \think\Exception
     * @throws \think\exception\PDOException
     */
    private function updateLastLogin(int $admin_id): void
    {
        Db::name('shop_admin')->where('id', $admin_id)->update([
            'login_ip'   => request()->ip(),
            'login_time' => time(),
        ]);
    }

    /**
     * 政策协议
     * @input int id
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function agreement()
    {
        $id = (int)input('id');

        if (!in_array($id, [Policy::TYPE_USER_SERVICE, Policy::TYPE_PRIVACY])) {
            http_response_code(404);
            exit();
        }

        $policy = (function () use ($id) {
            $lang = \app\shop\model\Lang::fetchByLangCode(\app\shop\model\Lang::LANG_CODE_VI);
            if (!$lang) {
                Log::error('找不到语言');
                http_response_code(404);
                exit();
            }
            $policy = Policy::fetchTypeByLangId($id, $lang->id);
            if (!$policy) {
                Log::error('找不到政策协议');
                http_response_code(404);
                exit();
            }

            return $policy;
        })();

        $this->assign('content', $policy->content);

        return $this->fetch();
    }
}