<?php
declare(strict_types=1);

namespace app\shopapi\controller;

use think\Db;

class Auth extends Common
{

    const PHONE_COUNTRY_CODE          = 84;

    /**
     * 登录
     * @return void
     */
    public function login()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        // 参数验证
        $validate = validate('AuthLogin');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $account = input('post.account');

        //手机号才要验证
        if (is_numeric($account)) {
            $phoneCheck = phoneCheck($account, self::PHONE_COUNTRY_CODE);
            if ($phoneCheck === false) {
                datamsg(400, lang("电话号码格式错误"));
            } else {
                $account = $phoneCheck;
            }
        }


        $shop_admin = (function() use ($account) {
            if (is_numeric($account)) {
                return Db::name('shop_admin')
                    ->where('phone', $account)
                    ->where('is_delete', 0)
                    ->find();
            }

            // member 邮箱登录
            $memberID = Db::name('member')
                ->where('email', $account)
                ->value('id');
            if ($memberID === null) {
                return null;
            }

            return Db::name('shop_admin')
                ->where('user_id', $memberID)
                ->where('is_delete', 0)
                ->find();
        })();

        if ($shop_admin === null) {
            datamsg(400, '账号或密码错误');
        }

        if ($shop_admin['password'] !== md5(input('post.password'))) {
            datamsg(400, '账号或密码错误');
        }

        if ((int)$shop_admin['open_status'] === 0) {
            datamsg(400,'账号已锁定，登录失败');
        }

        $token = Db::name('member_token')
            ->where('shop_admin_id', $shop_admin['id'])
            ->value('token');

        if ($token === null) {
            $token = md5(uniqid());
            Db::name('member_token')
                ->insert([
                    'token' => $token,
                    'shop_admin_id' => $shop_admin['id']
                ]);
        }

        // 更新登录状态
        Db::name('shop_admin')
            ->where('id', $shop_admin['id'])
            ->update([
                'login_ip' => request()->ip(),
                'login_time' => time()
            ]);

        // 是否完成商家认证
        $check = [];
        if ((int)$shop_admin['shop_id'] === 0) { // 入驻状态验证
            $check['type'] = 1;
            // 是否完成邮箱认证
            $check['email'] = (int)$shop_admin['user_id'] !== 0 ? 1 : "";
            // 是否完成入驻申请
            $apply_info = Db::name('apply_info')
                ->where('shop_admin_id', $shop_admin['id'])
                ->order('id', 'desc')
                ->find();
            $check['pay_fail'] = '';
            $check['pay'] = '';
            $check['apply_fail'] = '';
            $check['apply'] = '';
            if ($apply_info !== null) {
                switch ((int)$apply_info['checked']) {
                    case 0:
                        $check['apply'] = 1;
                        $check['apply_fail'] = '';
                        break;
                    case 1:
                        $check['apply'] = 2;
                        $check['apply_fail'] = '';
                        break;
                    case 2:
                    default:
                        $check['apply'] = 3;
                        $check['apply_fail'] = $apply_info['remarks'];
                        break;
                }

                $apply_config = Db::name('apply_config')
                    ->where('id',1)
                    ->where('status', 1)
                    ->find();

                // 是否缴纳保证金
                if ($apply_config && $apply_config['amount'] > 0) {
                    $check['pay'] = $shop_admin['rz_pay'];
                    if ((int)$shop_admin['rz_pay'] === 3) {
                        $rz_order = Db::name('rz_pic')
                            ->where('apply_id', $apply_info['id'])
                            ->order('id','DESC')
                            ->find();
                        $check['pay_fail'] = $rz_order['remarks'];
                    }
                } else {
                    $check['pay'] = 2;
                }
            }
        } else {
            $shop = Db::name('shops')
                ->where('id', $shop_admin['shop_id'])
                ->find();
            if ((int)$shop['normal'] !== 1) {
                datamsg(400,'您的店铺已注销，登录失败');
            }
        }

        datamsg(200, '登录成功', [
            'token' => $token,
            'info' => $shop_admin,
            'check' => $check
        ]);
    }
}