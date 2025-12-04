<?php

namespace app\api\controller;

use app\api\model\Member as MemberModel;
use app\api\validate\Member as MemberValidate;
use app\api\validate\MemberChangePhone as ChangePhoneValidate;
use app\api\validate\MemberInfoSetPwd as SetPwdValidate;
use app\common\model\EmailCode as EmailCodeModel;
use app\common\model\SmsCode as SmsCodeModel;
use app\Service\LockService;
use app\Service\Notification\NotificationService;
use app\Service\SmsVerifyService;
use app\Service\UserService;
use think\Db;
use think\Log;
use function app\internal\phoneNumberCreate;
use function app\internal\phoneNumberNormalize;

class MemberInfo extends Common
{

    /**
     * 读取用户资料
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function readprofile()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] >= 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $userId = $tokenRes['user_id'];

        $member = Db::name('member')
            ->where('id', (int)$userId)
            ->field('id,user_name,phone,email,headimgurl,integral,sex,birth,email,oauth,shop_id,supplier_id,balance,live,country_code,password,auth_phone, auth_phone_country_code')
            ->find();
        if ($member === null) {
            datamsg(400, '信息有误,获取失败', ['status' => 400]);
        }

        //判断第三方登录密码是否改过
        if (empty($member['password'])) {
            $member['password_can'] = 0;
        } else {
            $member['password_can'] = 1;
            if ($member['password'] == pwdEncrypt('ARYIypB3x7MRVTZaisaHNQDCjEuU9ZMj')) {
                $member['password_can'] = 0;
            }
        }
        unset($member['password']);

        if ($member['country_code'] == '84') {
            $member['phone'] = phoneNumberNormalize($member['phone']);
        }
        // 优惠券数量
        $member['coupon_num'] = Db::name('member_coupon')->alias('a')
            ->join('sp_coupon b', 'a.coupon_id = b.id', 'LEFT')
            ->join('sp_shops c', 'a.shop_id = c.id', 'LEFT')
            ->where('a.user_id', $userId)->where('a.is_sy', 0)
            ->where('b.onsale', 1)
            ->where('c.open_status', 1)
            ->count();;

        // 用户店铺留言
        $member['leave_message_num'] = Db::name('leave_message')
            ->where('user_id', (int)$userId)
            ->where('is_read', 0)
            ->where('reply_time', 'gt', 0)
            ->count();

        // $member['headimgurl'] = url_format($member['headimgurl'], $this->webconfig['weburl']);
        // 默认头像
        $member['headimgurl'] = head_img_url($member['headimgurl']);
        $member['birth']      = $member['birth'] ? date('Y-m-d', $member['birth']) : '';

        $member['rz_zt'] = 0;
        if ((int)$member['shop_id'] > 0) {
            $member['rz_zt'] = (int)Db::name('apply_info')
                ->where('shop_id', (int)$member['shop_id'])
                ->order('apply_time desc')
                ->value('checked');
        }

        //订单数 1:待支付 2:待发货 3:待收货 4:待评价 5:退款/售后 6:全部
        // 待付款
        $member['pay_num'] = Db::name('order')
            ->where('user_id', (int)$userId)
            ->where('state', 0)
            ->where('fh_status', 0)
            ->where('order_status', 0)
            ->where('is_show', 1)
            ->count();

        // 待发货
        $member['send_num'] = Db::name('order')
            ->where('user_id', (int)$userId)
            ->where('state', 1)
            ->where('fh_status', 0)
            ->where('order_status', 0)
            ->where('is_show', 1)
            ->count();

        // 待收货
        $member['shou_num'] = Db::name('order')
            ->where('user_id', (int)$userId)
            ->where('state', 1)
            ->where('fh_status', 1)
            ->where('order_status', 0)
            ->where('is_show', 1)
            ->count();

        // 待评价--已完成
        $member['ping_num'] = Db::name('order')
            ->where('user_id', (int)$userId)
            ->where('state', 1)
            ->where('fh_status', 1)
            ->where('order_status', 1)
//            ->where('ping', 0)
            ->where('is_show', 1)
            ->count();

        // 退换货
//        $member['huan_num'] = Db::name('th_apply')
//            ->where('user_id', (int) $userId)
//            ->whereIn('apply_status', [0, 1])
//            ->count();
        $member['huan_num'] = Db::name('order_after_sale')
            ->where('user_id', (int)$userId)
            ->whereIn('status', [1, 2, 5])
            ->count();

        // 购物车数量
        $member['shopcar_num'] = (int)Db::name('cart')->alias('cart')
            ->join('sp_goods goods', 'cart.goods_id = goods.id', 'LEFT')
            ->join('sp_shops shop', 'cart.shop_id = shop.id', 'LEFT')
            ->where('cart.user_id', (int)$userId)
            ->where('goods.onsale', 1)
            ->where('shop.open_status', 1)
            ->count();

        $member['role'] = get_user_role($userId);

        // 判断是否主播
        $member['live_id'] = Db::name('live_member')
            ->where('uid', (int)$userId)
            ->where('status', 1)
            ->value('id');

        $member['member_auth_phone'] = $member['auth_phone'];
        $member['member_auth_phone_country_code'] = $member['auth_phone_country_code'];

        if ($member['auth_phone'] != '') {
            $member['auth_phone'] = '****' . substr($member['auth_phone'], -4);
        }

        $member['mix_email'] = mix_email((string)$member['email']);

        datamsg(200, '获取用户资料成功', $member);
    }


    /**
     * 获取消息未读条数
     */
    public function messageImCount()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg($tokenRes['status'], $tokenRes['mess']);
        } else { // 成功则返回$userId
            $userId = $tokenRes['user_id'];
        }

        $notification_read_ids = Db::name("notification_read")->where("user_id", $userId)->column("notification_id");
        if (!$notification_read_ids) {
            $notification_read_ids = [-1];
        }
        $regtime                              = db('member')->where('id', $userId)->value('regtime');
        $notification['platformMessageCount'] = 0;
        $platformMessageCount                 = Db::name("notification")->alias('a')
            ->field("id")
            ->where('type', 0)
            ->whereIn("user_id", [0, $userId])
            ->where("status", 1)
            ->where('create_time', ['egt', $regtime])
            ->whereNotIn('id', $notification_read_ids)
            ->count();

        $imcountnumtipsCount = Db::name("notification")->alias('a')
            ->field("id")
            ->where('type', 0)
            ->where("status", 1)
            ->where('create_time', ['egt', $regtime])
            ->count();

        //统计socket的im消息 读取的im消息
        $imcount    = 0;
        $sql        = "SELECT * FROM(SELECT id,message,is_read,usertype,messagetype,createtime,fromid AS F,toid AS T FROM sp_chat_message WHERE fromid='" . input('post.token') . "'  UNION SELECT id,message,is_read,usertype,messagetype,createtime,toid AS F,fromid AS T FROM sp_chat_message WHERE toid='" . input('post.token') . "' ORDER BY createtime DESC) sp GROUP BY T ORDER BY createtime DESC";
        $im_friends = Db::query($sql);
        if (!empty($im_friends)) {
            foreach ($im_friends as $key => $value) {
                $tUser = Db::name("member_token")->where("token", $value['T'])->find();
                $fUser = Db::name("member_token")->where("token", $value['F'])->find();
                if (!$tUser || !$fUser) {
                    continue;
                }
                $countsql = "SELECT COUNT(*) as msgcount FROM `sp_chat_message` WHERE fromid = '" . $value['T'] . "' and toid = '" . $value['F'] . "' AND is_read=0";
                $msgcount = Db::query($countsql);
                $imcount  += isset($msgcount[0]['msgcount']) && !empty($msgcount[0]['msgcount']) ? (int)$msgcount[0]['msgcount'] : 0;
            }
        }
        $members['imcountnum']          = $imcount + $platformMessageCount;
        $members['imcountnumtips']      = $members['imcountnum'] > 10 ? "10+" : $members['imcountnum'];
        $members['notificationnumtips'] = $platformMessageCount > 10 ? "10+" : $platformMessageCount;
        datamsg(200, '获取用户资料成功', $members);
    }

    /**
     * 设置个人基本资料
     * @param $user_name，昵称
     * @param $sex，性别
     * @param $birth，生日
     * @param $headimgurl，头像链接(可不传)
     * @return void
     */
    public function editprofile()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];

        // 参数验证
        $validate = validate('MemberEditProfile');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $data_info = [];
        $user_name = (string)input('post.user_name');
        $regex     = '/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}]/u';
        if (preg_match($regex, $user_name)) {
            datamsg(400, '不允许使用表情');
        }
        if ($user_name !== '') {
            $data_info['user_name'] = $user_name;
        }

        if ((string)input('post.sex') !== '') {
            $data_info['sex'] = (int)input('post.sex');
        }

        if ((string)input('post.birth') !== '') {
            $data_info['birth'] = strtotime((string)input('post.birth'));
        }

        if ((string)input('post.headimgurl') !== '') {
            $data_info['headimgurl'] = (string)input('post.headimgurl');
        }

        if (isset($data_info['headimgurl'])) {
            // 旧头像
            $old_head_img_url = Db::name('member')
                ->where('id', $userId)
                ->value('headimgurl');
        }

        if (!empty($data_info)) {
            try {
                Db::name('member')->where('id', (int)$userId)->update($data_info);
            } catch (\Exception $e) {
                datamsg(400, '设置失败');
            }

            if (!empty($old_head_img_url) && file_exists('./' . $old_head_img_url)) {
                @unlink('./' . $old_head_img_url);
            }
        }
        datamsg(200, '设置成功', ['data' => ['status' => 200], 'info' => $data_info]);
    }

    /**
     * 设置密码，当密码未设置时
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function setpwd()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $userId = $tokenRes['user_id'];

        $validate = new SetPwdValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $userModel = (new MemberModel())->where('id', $userId)->find();
        if ($userModel['password'] !== '') {
            datamsg(400, '密码已设置');
        }

        $password = trim(input('post.password'));

        try {
            (new MemberModel())->save(['password' => pwdEncrypt($password)], ['id' => $userId]);
        } catch (\Exception $e) {
            datamsg(400, '设置失败');
        }

        try {
            //修改密码app推送
            NotificationService::sendAppNotificationByUserId([
                'user_id' => $userId,
                'title'   => 'Đặt mật khẩu thành công',
                'body'    => 'Mật khẩu tài khoản của bạn đã được thay đổi thành công. Nếu không phải do bạn thực hiện, vui lòng liên hệ ngay với bộ phận chăm sóc khách hàng để được hỗ trợ.'
            ]);
        } catch (\Exception $e) {
            Log::notice($e->getTraceAsString());
        }
        datamsg(200, '密码重置成功');
    }

    /**
     * 找回密码
     * @param $email邮箱
     * @param $emailCode邮箱验证码
     * @param $password密码
     * @param $repwd确认密码
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function findBackPwd()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $current = (int)input('post.current', 1);

        if (!in_array($current, [1, 0])) {
            datamsg(400, '类型错误');
        }

        $userInfo = null;

        if ($current === 0) { // 通过手机号找回密码
            // 验证参数
            $validate = new MemberValidate();
            if (!$validate->scene('find_backphone_pwd')->check(input('post.'))) {
                datamsg('400', $validate->getError());
            }
            unset($validate);

            $phoneCountryCode = input('post.country_code', '84', 'trim');
            $phoneNumber      = input('post.phone');
            $phoneCode        = input('post.phonecode');

            try {
                $phone = phoneNumberCreate($phoneNumber, $phoneCountryCode);
            } catch (Exception $e) {
                datamsg(400, '手机号格式错误');
            }

            // 判断手机号验证码
            try {
                SmsVerifyService::instance(SmsVerifyService::TYPE_MEMBER_FORGET_AND_SET_PASSWORD)->checkCode($phone, $phoneCode);
            } catch (\Exception $e) {
                datamsg(400, $e->getMessage());
            }

            // 获取账号信息
            $userInfo = Db::name("member")->where('auth_phone_country_code', $phone->countryCode())->where("auth_phone", $phone->number())->find();
            if (!$userInfo) {
                $userInfo = Db::name("member")->where('auth_phone_country_code', '')->where("auth_phone", $phone->number())->find();
            }

            if (!$userInfo) {
                datamsg(400, '手机号未注册');
            }
        }

        if ($current === 1) { // 通过邮箱找回密码
            // 验证参数
            $validate = new MemberValidate();
            if (!$validate->scene('find_backemail_pwd')->check(input('post.'))) {
                datamsg('400', $validate->getError());
            }
            unset($validate);
            $email     = trim(input('post.email'));
            $emailCode = trim(input('post.emailCode'));

            // 验证邮箱验证码
            $checkEmailCode = (new EmailCodeModel())->checkSmsCode($emailCode, $email, 3, false);
            if ($checkEmailCode['status'] == 400) {
                datamsg(400, $checkEmailCode['mess']);
            }

            $userInfo = Db::name("member")->where("email", $email)->find();
            if (!$userInfo) {
                datamsg(400, '当前邮箱没有注册，请先注册');
            }
        }

        $password = trim(input('post.password'));

        if (pwdEncrypt($password) == $userInfo['password']) {
            datamsg(400, "密码和之前一致，请更换");
        }

        try {
            (new MemberModel())->save(['password' => pwdEncrypt($password)], ['id' => $userInfo['id']]);
        } catch (\Exception $e) {
            datamsg(400, '密码重置失败');
        }

        try {
            //修改密码app推送
            NotificationService::sendAppNotificationByUserId([
                'user_id' => $userInfo['id'],
                'title'   => 'Đổi mật khẩu thành công',
                'body'    => 'Mật khẩu tài khoản của bạn đã được thay đổi thành công. Nếu không phải do bạn thực hiện, vui lòng liên hệ ngay với bộ phận chăm sóc khách hàng để được hỗ trợ.'
            ]);
        } catch (\Exception $e) {
            Log::notice($e->getTraceAsString());
        }

        datamsg(200, '密码重置成功');
    }

    /**
     * 修改登录密码
     * @param $current，默认1邮箱修改
     * @param $email，邮箱
     * @param $code，邮箱验证码
     * @param $pwd，密码
     * @param $repeatPwd，重复密码
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function editpwd()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $userId = $tokenRes['user_id'];

        $data['current']  = (int)input('post.current', 1);
        $data['phone']    = trim(input('post.phone'));
        $data['code']     = trim(input('post.code'));
        $data['password'] = trim(input('post.pwd'));
        $data['email']    = trim(input('post.email'));

        if ($data['password'] != input('post.repeatPwd')) {
            datamsg(400, '密码与重复密码不一致');
        }

        $userModel = new MemberModel();
        $userInfo  = $userModel->where('id', $userId)->field('password,auth_phone_country_code,auth_phone,email,paypwd')->find();

        $data['password'] = pwdEncrypt($data['password']);
        if ($userInfo['paypwd'] == $data['password']) {
            datamsg(400, '新密码不能与支付密码相同');
        }

        if ($userInfo['password'] == $data['password']) {
            datamsg(400, '新密码不能与旧密码相同');
        }

        if (!empty($userInfo['auth_phone']) || !empty($userInfo['email'])) {
            if (!in_array($data['current'], [0, 1])) {
                datamsg(400, '类型错误');
            }

            if ($data['current'] == 0) {
                if (empty($userInfo['auth_phone'])) {
                    datamsg(400, '该账号不能通过手机号修改登录密码');
                }
                // 判断手机号是不是属于该用户
                if ($data['phone'] != $userInfo['auth_phone']) {
                    datamsg(400, '手机号错误');
                }

                try {
                    // 判断验证码
                    SmsVerifyService::instance(SmsVerifyService::TYPE_MEMBER_FORGET_AND_SET_PASSWORD)->checkCode(
                        phoneNumberCreate($userInfo['auth_phone'],$userInfo['auth_phone_country_code']),
                        $data['code'],
                    );
                } catch (\Exception $e) {
                    datamsg(400, $e->getMessage());
                }
            }

            if ($data['current'] == 1) {
                if (empty($userInfo['email'])) {
                    datamsg(400, '该账号不能通过邮箱修改登录密码');
                }
                // 判断邮箱是不是属于该用户
                if ($data['email'] != $userInfo['email']) {
                    datamsg(400, '邮箱错误');
                }
                $checkEmailCode = (new EmailCodeModel())->checkSmsCode($data['code'], $data['email'], 3, false);
                if ($checkEmailCode['status'] == 400) {
                    datamsg(400, $checkEmailCode['mess']);
                }
            }
        }

        try {
            $userModel->save(['password' => $data['password']], ['id' => $userId]);
        } catch (\Exception $e) {
            datamsg(400, '密码重置失败');
        }

        try {
            //修改密码app推送
            NotificationService::sendAppNotificationByUserId([
                'user_id' => $userId,
                'title'   => 'Đổi mật khẩu thành công',
                'body'    => 'Mật khẩu tài khoản của bạn đã được thay đổi thành công. Nếu không phải do bạn thực hiện, vui lòng liên hệ ngay với bộ phận chăm sóc khách hàng để được hỗ trợ.'
            ]);
        } catch (\Exception $e) {
            Log::notice($e->getTraceAsString());
        }
        datamsg(200, '密码重置成功');
    }

    //修改支付密码
    public function editpaypwd()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];

        if (!input('post.old_pwd')) {
            datamsg(400, '旧支付密码不能为空', array('status' => 400));
        }

        if (!input('post.paypwd')) {
            datamsg(400, '新支付密码不能为空', array('status' => 400));
        }

        if (!input('post.confirm_pwd')) {
            datamsg(400, '确认密码不能为空', array('status' => 400));
        }

        $lock_key = 'pay_password:edit:' . $userId;
        LockService::checkLock($lock_key, 3);

        $old_pwd     = input('post.old_pwd');
        $paypwd      = input('post.paypwd');
        $confirm_pwd = input('post.confirm_pwd');

        $member_paypwd = Db::name('member')->where('id', $userId)->value('paypwd');
        if (!$member_paypwd) {
            datamsg(400, '请先设置支付密码，修改失败', array('status' => 400));
        } else {
            if ($member_paypwd != pwdEncrypt($old_pwd)) {
                datamsg(400, '旧支付密码错误', array('status' => 400));
            }
        }

        if (!preg_match("/^\\d{6}$/", $paypwd)) {
            datamsg(400, '支付密码只能为6位数字组成', array('status' => 400));
        }

        if ($paypwd == $old_pwd) {
            datamsg(400, '新支付密码不能和旧支付密码相同', array('status' => 400));
        }

        if ($confirm_pwd != $paypwd) {
            datamsg(400, '确认密码不正确', array('status' => 400));
        }

        $count = Db::name('member')->update(array('paypwd' => pwdEncrypt($paypwd), 'id' => $userId));
        if ($count > 0) {
            datamsg(200, '修改支付密码成功', array('status' => 200));
        } else {
            datamsg(400, '修改支付密码失败', array('status' => 400));
        }
    }

    //获取用户手机号
    public function getUserPhone()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else { // 成功则返回$userId
            $userId = $tokenRes['user_id'];
        }
        $userModel = new MemberModel();
        $userinfo  = $userModel->field('phone,email')->where('id', $userId)->find();
        if ($userinfo) {
            $result['phone'] = $userinfo['phone'] ? $userinfo['phone'] : '';
            $result['email'] = $userinfo['email'] ? $userinfo['email'] : '';
            datamsg(200, '获取用户手机号成功', $result);
        } else {
            datamsg(400, '获取用户手机号失败');
        }
    }

    /**
     * 判断用户支付密码设置与否
     * @return void
     */
    public function pdpaypwd()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else { // 成功则返回$userId
            $userId = $tokenRes['user_id'];
        }
        $paypwd = Db::name('member')->where('id', $userId)->value('paypwd');
        if ($paypwd) {
            $zhifupwd = 1;
        } else {
            $zhifupwd = 0;
        }
        datamsg(200, '获取用户手机号成功', array('zhifupwd' => $zhifupwd));
    }

    /**
     * 设置支付密码
     * @param $email，邮箱
     * @param $code，验证码
     * @param $pay_pwd，支付密码
     * @param $pre_pwd，重复支付密码
     * @param $current，1为邮箱设置
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function setPayPwd()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];

        $data['current']   = (int)input('post.current', 1);
        $data['email']     = trim(input('post.email'));
        $data['phone']     = trim(input('post.phone'));
        $data['phonecode'] = trim(input('post.code'));
        $data['paypwd']    = trim(input('post.pay_pwd'));

        if (input('post.pay_pwd') != input('post.pre_pwd')) {
            datamsg(400, '密码与重复密码不一致');
        }

        $userModel = new MemberModel();
        $userInfo  = $userModel->where('id', $userId)->field('phone,auth_phone_country_code,auth_phone,email,password,paypwd')->find();

        if ($userInfo['paypwd'] == pwdEncrypt($data['paypwd'])) {
            datamsg(400, '新密码不能与旧密码相同');
        }

        if ($userInfo['password'] == pwdEncrypt($data['paypwd'])) {
            datamsg(400, '支付密码不能与登录密码相同');
        }

        if (!empty($userInfo['auth_phone']) || !empty($userInfo['email'])) {
            if (!in_array($data['current'], [0, 1])) {
                datamsg(400, '类型错误');
            }

            if ($data['current'] == 0) {
                if (empty($userInfo['auth_phone'])) {
                    datamsg(400, '该账号不能通过手机号修改支付密码');
                }
                // 判断手机号是不是属于该用户
                if ($data['phone'] != $userInfo['auth_phone']) {
                    datamsg(400, '手机号错误');
                }

                try {
                    // 判断验证码
                    SmsVerifyService::instance(SmsVerifyService::TYPE_MEMBER_SET_PAY_PASSWORD)->checkCode(
                        phoneNumberCreate($userInfo['auth_phone'], $userInfo['auth_phone_country_code']),
                        $data['phonecode'],
                    );
                } catch (\Exception $e) {
                    datamsg(400, $e->getMessage());
                }
            }

            if ($data['current'] == 1) {
                if (empty($userInfo['email'])) {
                    datamsg(400, '该账号不能通过邮箱修改支付密码');
                }
                // 判断邮箱是不是属于该用户
                if ($data['email'] != $userInfo['email']) {
                    datamsg(400, '邮箱错误');
                }
                $checkEmailCode = (new EmailCodeModel())->checkSmsCode($data['phonecode'], $data['email'], 5, false);
                if ($checkEmailCode['status'] == 400) {
                    datamsg(400, $checkEmailCode['mess']);
                }
            }
        }

        try {
            $userModel->save(['paypwd' => pwdEncrypt($data['paypwd'])], ['id' => $userId]);
        } catch (\Exception $e) {
            datamsg(400, '支付密码设置失败');
        }
        datamsg(200, '支付密码设置成功');
    }

    //更换新的登录账号
    public function editPhone()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else { // 成功则返回$userId
            $userId = $tokenRes['user_id'];
        }

        $data['email']     = input('post.email');
        $data['phone']     = input('post.phone');
        $data['phonecode'] = input('post.code');
        $data['current']   = input('post.current');

        if ($data['current'] == 0) {
            $userInfo = Db::name("member")->where("phone", $data['phone'])->find();
            if ($userInfo) {
                datamsg(400, '当前手机已经存在，不能修改');
            }
            $validate = $this->validate($data, 'Member.edit_phone');
            if ($validate !== true) {
                datamsg(400, $validate);
            }
            $smsCodeModel = new SmsCodeModel();
            $checkSmsCode = $smsCodeModel->checkSmsCode($data['phonecode'], $data['phone'], 6);
            if ($checkSmsCode['status'] == 400) {
                datamsg(400, $checkSmsCode['mess']);
            }
            $userModel = new MemberModel();
            $userInfo  = $userModel::get($userId);
            if ($userInfo['phone'] == $data['phone']) {
                datamsg(400, '新手机号不能与旧手机号相同');
            }
            $updatePhone = $userModel->save(['phone' => $data['phone']], ['id' => $userId]);
        } else {
            $userInfo = Db::name("member")->where("email", $data['email'])->find();
            if ($userInfo) {
                datamsg(400, '当前邮箱已经存在，不能修改');
            }
            $validate = $this->validate($data, 'Member.edit_email');
            if ($validate !== true) {
                datamsg(400, $validate);
            }
            // 判断邮箱
            $EmailCodeModel = new EmailCodeModel();
            $checkSmsCode   = $EmailCodeModel->checkSmsCode($data['phonecode'], $data['email'], 6);
            if ($checkSmsCode['status'] == 400) {
                datamsg(400, $checkSmsCode['mess']);
            }
            $userModel = new MemberModel();
            $userInfo  = $userModel::get($userId);
            if ($userInfo['email'] == $data['email']) {
                datamsg(400, '新邮箱不能与旧邮箱相同');
            }
            $updatePhone = $userModel->save(['email' => $data['email']], ['id' => $userId]);
        }
        if ($updatePhone) {
            datamsg(200, '修改成功');
        } else {
            datamsg(400, '修改失败');
        }
    }


    //更换新的登录账号
    public function editBindLogin()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else { // 成功则返回$userId
            $userId = $tokenRes['user_id'];
        }

        $data['email']     = input('post.email');
        $data['phone']     = input('post.phone');
        $data['phonecode'] = input('post.code');
        $data['current']   = input('post.current');

        if ($data['current'] == 0) {
            $userInfo = Db::name("member")->where("phone", $data['phone'])->find();
            if ($userInfo) {
                datamsg(400, '当前手机已经存在，不能绑定');
            }
            $validate = $this->validate($data, 'Member.edit_phone');
            if ($validate !== true) {
                datamsg(400, $validate);
            }
            $smsCodeModel = new SmsCodeModel();
            $checkSmsCode = $smsCodeModel->checkSmsCode($data['phonecode'], $data['phone'], 6);
            if ($checkSmsCode['status'] == 400) {
                datamsg(400, $checkSmsCode['mess']);
            }
            $userModel = new MemberModel();
            $userInfo  = $userModel::get($userId);
            if ($userInfo['phone'] == $data['phone']) {
                datamsg(400, '新手机号不能与旧手机号相同');
            }

            if (empty($userInfo['phone'])) {
                $num = $this->getIntegralValue(3); //获取积分
                $this->addIntegral($userId, $num, 3);
            }

            $updatePhone = $userModel->save(['phone' => $data['phone']], ['id' => $userId]);
        } else {
            $userInfo = Db::name("member")->where("email", $data['email'])->find();
            if ($userInfo) {
                datamsg(400, '当前邮箱已经存在，不能修改');
            }
            $validate = $this->validate($data, 'Member.edit_email');
            if ($validate !== true) {
                datamsg(400, $validate);
            }
            // 判断邮箱
            $EmailCodeModel = new EmailCodeModel();
            $checkSmsCode   = $EmailCodeModel->checkSmsCode($data['phonecode'], $data['email'], 6);
            if ($checkSmsCode['status'] == 400) {
                datamsg(400, $checkSmsCode['mess']);
            }
            $userModel = new MemberModel();
            $userInfo  = $userModel::get($userId);
            if ($userInfo['email'] == $data['email']) {
                datamsg(400, '新邮箱不能与旧邮箱相同');
            }
            $updatePhone = $userModel->save(['email' => $data['email']], ['id' => $userId]);
        }
        if ($updatePhone) {
            datamsg(200, '修改成功');
        } else {
            datamsg(400, '修改失败');
        }

    }

    //我的积分明细
    public function getIntegralList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else { // 成功则返回$userId
            $userId = $tokenRes['user_id'];
        }
        $page = input('post.page');
        if ($page && preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            $perpage = 20;
            $offset  = ($page - 1) * $perpage;
            $list    = db('member_integral')->where(['user_id' => $userId])->limit($offset, $perpage)->select();
            count($list) < 1 && datamsg(200, '暂无更多数据', 'arr');

            foreach ($list as $k => $v) {
                $list[$k]['addtime'] = date('Y-m-d H:i:s', $v['addtime']);
                $list[$k]['log']     = $this->getIntegralTitle($v['type']);
                $list[$k]['class']   = $v['class'] == 0 ? lang('奖励+') : lang('消费-');
            }
        } else {
            datamsg(400, '缺少页面参数', array('status' => 400));
        }

        datamsg(200, '成功', $list);
    }

    //获取积分数量
    public function getUserIntegral()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $userId = $tokenRes['user_id'];
        }
        $memberModel = new MemberModel();
        $integralNum = $memberModel->getUserIntegral($userId);
        datamsg(200, '获取成功', array('integral' => $integralNum));
    }

//     public function getWechatMiniProgramQrcode(){
//         $tokenRes = $this->checkToken();
//         if($tokenRes['status'] == 400){ // 400返回错误描述
//             return json($tokenRes);
//         }else{ // 成功则返回$userId
//             $userId = $tokenRes['user_id'];
//         }
//
//
//         $weChatApp = Factory::miniProgram($this->wechatConfig);
//
//         $response = $weChatApp->app_code->getUnlimit('scene1', [
//             'page'  => 'pages/tabBar/my',
//             'width' => 600,
//         ]);
// // $response 成功时为 EasyWeChat\Kernel\Http\StreamResponse 实例，失败为数组或你指定的 API 返回类型
//
// // 保存小程序码到文件
//         if ($response instanceof \EasyWeChat\Kernel\Http\StreamResponse) {
//             $filename = $response->saveAs('/public/qr/', $userId.'.png');
//         }
//
//         datamsg(200, '获取成功', 'https://uqu.ltd/'.$filename);
//
// //        $res = $weChatApp->auth->session($code);
// //        if(!empty($res['openid'])){
// //            datamsg(200, '获取成功', $res);
// //        }else{
// //            datamsg(400,'获取失败');
// //        }
//
//
//     }

    public function getUserInfoByPhone()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $phone = input('post.phone');
        if (empty($phone)) {
            datamsg(400, '缺少手机号参数');
        }
        $userModel = new MemberModel();
        $userInfo  = $userModel->getUserInfoByPhone($phone);
        if ($userInfo) {
            $userInfo['headimgurl'] = head_img_url($userInfo['headimgurl']);
            datamsg(200, '获取用户信息成功', $userInfo);
        } else {
            datamsg(400, '未查到该用户信息');
        }
    }

    public function hasPayPwd()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            return json($tokenRes);
        } else { // 成功则返回$userId
            $userId = $tokenRes['user_id'];
        }
        $userModel = new MemberModel();
        $result    = $userModel->hasPayPwd($userId);
        datamsg($result['status'], $result['mess'], $result['data']);
    }

    //注销账号
    public function cancelAccount()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $userId = $tokenRes['user_id'];
        }
        $memberModel = new MemberModel();
        $member      = $memberModel->where('id', $userId)->find();
        if (empty($member)) {
            datamsg('400', '参数错误');
        }

        // 启动事务
        Db::startTrans();
        try {
            $memberModel->where('id', $userId)->update(['is_cancel' => 2]);
            // 提交事务
            Db::commit();
            datamsg('200', '注销成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg('400', '注销失败');
        }
    }

    public function getBalance()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $userId = $tokenRes['user_id'];
        }
        $data['balance'] = Db::name('member')->where(['id' => $userId])->value('balance');
        datamsg('200', '操作成功', $data);
    }

    public function changePhone() {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $userId = $tokenRes['user_id'];

        // 参数验证
        $validate = new ChangePhoneValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $countryCode = trim(input('post.country_code'));
        $phoneNumber = trim(input('post.phone'));
        $code        = trim(input('post.code'));

        try {
            $phone = phoneNumberCreate($phoneNumber, $countryCode);
        } catch (\Exception $e) {
            datamsg(400, '电话号码格式错误');
        }

        try {
            SmsVerifyService::instance(SmsVerifyService::TYPE_MEMBER_CHANGE_PHONE_NEW_PHONE)->checkCode($phone, $code);
        } catch (\Exception $e) {
            datamsg(400, $e->getMessage());
        }

        // 判断邮箱是否已存在
        if (Db::name('member')->where('auth_phone_country_code', $phone->countryCode())->where('auth_phone', $phone->number())->value('1')) {
            datamsg('400', '该手机号已存在');
        }

        // 判断邮箱是否已存在
        if (Db::name('member')->where('auth_phone_country_code', '')->where('auth_phone', $phone->number())->value('1')) {
            datamsg('400', '该手机号已存在');
        }

        try {
            Db::name('member')->where(['id' => $userId])->update([
                'auth_phone_country_code' => $phone->countryCode(),
                'auth_phone'              => $phone->number(),
            ]);
        } catch (\Exception $e) {
            datamsg('400', '操作失败');
        }

        try {
            //修改邮箱app推送
            NotificationService::sendAppNotificationByUserId([
                'user_id' => $userId,
                'title'   => 'Thay đổi số điện thoại thành công',
                'body'    => 'Số điện thoại tài khoản của bạn đã được thay đổi thành công. Nếu không phải do bạn thực hiện, vui lòng liên hệ ngay với bộ phận chăm sóc khách hàng để được hỗ trợ."'
            ]);
        } catch (\Exception $e) {
            Log::notice($e->getTraceAsString());
        }

        datamsg('200', '操作成功');
    }


    /**
     * 修改登录邮箱
     * @param $email，邮箱
     * @param $email_code，邮箱验证码
     * @return void
     * @throws \think\Exception
     * @throws \think\exception\PDOException
     */
    public function changeEmail()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $userId = $tokenRes['user_id'];

        // 参数验证
        $validate = validate('MemberChangeEmail');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        // 判断邮箱 验证码
        $checkSmsCode = (new EmailCodeModel())->checkSmsCode(input('post.email_code'), input('post.email'), 8);
        if ($checkSmsCode['status'] == 400) {
            datamsg(400, $checkSmsCode['mess']);
        }
        unset($checkSmsCode);

        // 判断邮箱是否已存在
        if (Db::name('member')->where('email', input('post.email'))->count() > 0) {
            datamsg('400', '该邮箱已存在');
        }

        try {
            Db::name('member')->where(['id' => $userId])->update(['email' => input('post.email')]);
        } catch (\Exception $e) {
            datamsg('400', '操作失败');
        }

        try {
            //修改邮箱app推送
            NotificationService::sendAppNotificationByUserId([
                'user_id' => $userId,
                'title'   => 'Thay đổi email thành công',
                'body'    => 'Email tài khoản của bạn đã được thay đổi thành công. Nếu không phải do bạn thực hiện, vui lòng liên hệ ngay với bộ phận chăm sóc khách hàng để được hỗ trợ.'
            ]);
        } catch (\Exception $e) {
            Log::notice($e->getTraceAsString());
        }

        datamsg('200', '操作成功');
    }

    public function setPushClientId()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $userId         = $tokenRes['user_id'];
        $push_client_id = input('post.push_client_id');
        if ($push_client_id) {
            $res = Db::name('member')->where(['id' => $userId])->update(['push_client_id' => $push_client_id]);
            if ($res) {
                datamsg('200', '操作成功');
            }
        }
        datamsg('400', '操作失败');
    }

    //绑定认证手机号
    public function bindPhone()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $user_id = $tokenRes['user_id'];
        $phone   = input('post.phone');
        $code    = input('post.code');
        if (empty($phone) || empty($code)) {
            datamsg('400', '参数错误');
        }
        try {
            $phone = phoneNumberCreate($phone)->number();
        } catch (\Exception $e) {
            datamsg('400', '手机号码格式错误');
        }

        $smsCodeModel = new SmsCodeModel();
        $result       = $smsCodeModel->checkSmsCode($code, $phone, SmsCodeModel::PHONE_VERIFICATION);
        if ($result['status'] != 200) {
            datamsg('400', $result['mess']);
        }

        UserService::bindPhone($user_id, $phone);

        datamsg('200', '操作成功');
    }
}
