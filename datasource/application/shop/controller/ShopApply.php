<?php
declare(strict_types=1);

namespace app\shop\controller;

use app\common\model\EmailCode;
use think\Controller;
use think\Db;
use think\Lang;

class ShopApply extends Controller
{
    const SEND_EMAIL_CODE_TYPE = 8;
    const DEFAULT_LANG_CODE    = 'vnm';
    private int $admin_id;

    public function _initialize()
    {
        parent::_initialize();
        if (session('shopadmin_id') === null) {
            $this->redirect('login/index');
        }
        $this->admin_id = (int) session('shopadmin_id');

        Lang::range(self::DEFAULT_LANG_CODE);
    }

    /**
     * 申请入驻
     * @return mixed
     */
    public function index()
    {
        $shop_admin = Db::name('shop_admin')
            ->where('id', $this->admin_id)
            ->find();
        if ($shop_admin === null) {
            $this->redirect('login/index');
        }

        // 获取最后一条审核记录
        $last_apply_info = Db::name('apply_info')
            ->where('shop_admin_id', $this->admin_id)
            ->order('apply_time desc')
            ->find();

        // 表单提交
        if (request()->isPost()) {
            if ($last_apply_info !== null && $last_apply_info['checked'] === 0) {
                return json(['status' => 0, 'mess' => '您提交的入驻申请正在审核中，请耐心等待']);
            }

            $validate = validate('ShopApplyIndex');
            if (!$validate->check(input('post.'))) {
                return json(['status' => 0, 'mess' => $validate->getError()]);
            }

            $email = input('post.email/s');
            // 验证邮箱
            $checkSmsCode = (new EmailCode())->checkSmsCode(input('post.email_code'), $email,
                self::SEND_EMAIL_CODE_TYPE);
            if ($checkSmsCode['status'] == 400) {
                return json(['status' => 0, 'mess' => $checkSmsCode['mess']]);
            }
            unset($checkSmsCode);

            // 邮箱是否存在
            $member = Db::name('member')->where('email', $email)->find();
            if ($member !== null && ((int) $member['shop_admin_id'] !== 0 && $member['shop_admin_id'] !== $shop_admin['id'])) {
                return json(['status' => 0, 'mess' => '该邮箱已存在']);
            }

            if (Db::name('apply_info')
                    ->where('shop_name', (string) input('post.shop_name'))
                    ->where('checked', 'in', [0, 1])
                    ->count() > 0
            ) {
                return json(['status' => 0, 'mess' => '店铺名称已存在']);
            }

            if (Db::name('apply_info')
                    ->where('duty_number', (string) input('post.duty_number'))
                    ->where('checked', 'in', [0, 1])
                    ->count() > 0
            ) {
                return json(['status' => 0, 'mess' => '税号已被使用']);
            }

            // 分类
            if (Db::name('category')
                    ->where(['id' => input('post.cate_id'), 'pid' => 0, 'is_show' => 1])
                    ->count() == 0
            ) {
                return json(['status' => 0, 'mess' => '经营类目信息有误，申请失败']);
            }

            $data['shop_name']     = (string) input('post.shop_name');
            $data['logo']          = (string) input('post.logo');
            $data['duty_number']   = (string) input('post.duty_number');
            $data['apply_time']    = time();
            $data['shop_admin_id'] = $this->admin_id;
            $data['invite_code']   = $shop_admin['invite_code'];

            if ((int) input('post.apply_type') === 1) { // 个人入驻
                if (Db::name('apply_info')
                        ->where('sfz_num', (string) input('post.sfz_num'))
                        ->where('checked', 'in', [0, 1])
                        ->count() > 0
                ) {
                    return json(['status' => 0, 'mess' => '联系人身份证号码已被使用']);
                }
                $data['apply_type'] = 1;
                $data['contacts']   = (string) input('post.contacts');
                $data['sfz_num']    = (string) input('post.sfz_num');
                $data['sfzz_pic']   = (string) input('post.sfzz_pic');
                $data['sfzb_pic']   = (string) input('post.sfzb_pic');
                $data['telephone']  = (string) $shop_admin['phone'];
            } else { // 企业入驻
                if (Db::name('apply_info')
                        ->where('com_name', (string) input('post.com_name'))
                        ->where('checked', 'in', [0, 1])
                        ->count() > 0
                ) {
                    return json(['status' => 0, 'mess' => '公司名称已被使用']);
                }

                if (Db::name('apply_info')
                        ->where('faren_name', (string) input('post.faren_name'))
                        ->where('checked', 'in', [0, 1])
                        ->count() > 0
                ) {
                    return json(['status' => 0, 'mess' => '法人姓名已被使用']);
                }

                if (Db::name('apply_info')
                        ->where('fixed_phone', (string) input('post.fixed_phone'))
                        ->where('checked', 'in', [0, 1])
                        ->count() > 0
                ) {
                    return json(['status' => 0, 'mess' => '公司固定电话已被使用']);
                }
                $data['apply_type']  = 2;
                $data['com_name']    = (string) input('post.com_name');
                $data['faren_name']  = (string) input('post.faren_name');
                $data['fixed_phone'] = (string) input('post.fixed_phone');
                $data['zhizhao']     = (string) input('post.zhizhao');
                $data['zhizhao_two'] = (string) input('post.zhizhao_two');
            }

            // 启动事务
            Db::startTrans();
            try {
                // 创建更新用户
                if ($member === null) {
                    $recode    = createMemberInviteCode(); // 生成用户邀请码
                    $member_id = Db::name('member')->insertGetId([
                        'user_name'     => get_random_string(10),
                        'recode'        => $recode,
                        'country_code'  => $shop_admin['country_code'],
                        'phone'         => $shop_admin['phone'],
                        'password'      => $shop_admin['password'],
                        'email'         => $email,
                        'qrcodeurl'     => '',
                        'regtime'       => time(),
                        'register_type' => 6,
                        'shop_admin_id' => $shop_admin['id'],
                        'last_login_ip' => '',
                    ]);

                    // 生成二维码图片
                    Vendor('phpqrcode.phpqrcode');
                    $object = new \QRcode();
                    $imgrq  = date('Ymd', time());
                    if (!is_dir("./uploads/memberqrcode/".$imgrq)) {
                        mkdir("./uploads/memberqrcode/".$imgrq);
                    }
                    $weburl      = Db::name('config')
                        ->where('ca_id', 5)
                        ->where('ename', 'weburl')
                        ->field('value')
                        ->find();
                    $url         = $weburl['value']."/index/mobile/index.html?member_recode=".$recode;
                    $imgfilepath = "./uploads/memberqrcode/".$imgrq."/qrcode_".$member_id.".jpg";
                    $object->png($url, $imgfilepath, 'L', 10, 2);
                    $imgurlfile = "uploads/memberqrcode/".$imgrq."/qrcode_".$member_id.".jpg";
                    Db::name('member')->update([
                        'qrcodeurl'  => $imgurlfile,
                        'headimgurl' => url_format(''),
                        'id'         => $member_id,
                    ]);

                    Db::name('shop_admin')
                        ->where('id', $shop_admin['id'])
                        ->update(['user_id' => $member_id]);

                    $data['user_id'] = $member_id;
                } else {
                    Db::name('member')
                        ->where('id', $member['id'])
                        ->update([
                            'shop_admin_id' => $shop_admin['id'],
                            'country_code'  => $shop_admin['country_code'],
                            'phone'         => $shop_admin['phone'],
                        ]);
                    Db::name('shop_admin')
                        ->where('id', $shop_admin['id'])
                        ->update([
                            'user_id' => $member['id'],
                        ]);

                    $data['user_id'] = $member['id'];
                }

                // 增加申请记录
                $id = Db::name('apply_info')->insertGetId($data);

                // 增加入驻申请类目记录
                Db::name('manage_apply')->insert([
                    'cate_id'    => (int) input('post.cate_id'),
                    'apply_id'   => $id,
                    'apply_time' => time(),
                ]);

                // 提交事务
                Db::commit();

                return json(['status' => 1, 'mess' => lang('提交资料成功，请待审核')]);
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();

                return json(['status' => 0, 'mess' => '操作失败，请重试']);
            }
        }

        // 获取经营类目
        $cates    = array_map(function ($item) {
            $item['cate_name'] = getCateLangName($item['id'], self::DEFAULT_LANG_CODE);

            return $item;
        }, (array) Db::name('category')
            ->where('pid', 0)
            ->where('is_show', 1)
            ->field('id,cate_name')
            ->order('sort asc')
            ->select());
        $messtime = Db::name('config')->where('ename', 'messtime')->value('value');

        $this->assign('shop_admin', $shop_admin);
        $this->assign('cates', $cates);
        $this->assign('apply_info', $last_apply_info);
        $this->assign('messtime', $messtime?:0);

        return $this->fetch();
    }

    public function emailCode()
    {
        $email = input('email/s', '', 'trim');

        $validate = validate('ShopApplyEmailCode');
        if (!$validate->check(compact('email'))) {
            return json(['status' => 0, 'mess' => $validate->getError()]);
        }
        unset($validate);

        try {
            if (!$this->sendEmailCode($email, self::SEND_EMAIL_CODE_TYPE)) {
                return json(['status' => 0, 'mess' => '验证码发送失败']);
            }
        } catch (\RuntimeException $e) {
            return json(['status' => 0, 'mess' => $e->getMessage()]);
        }

        return json(['status' => 1, 'mess' => '验证码发送成功']);
    }

    /**
     * 发送验证吗
     * @param  string  $email
     * @param  int  $type
     * @return bool
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    private function sendEmailCode(string $email, int $type): bool
    {
        $emailCodeModel = new EmailCode();

        // 验证今日发送最大次数
        $dayMaxCount = get_config_value('maxcodenum') ?: 0;
        if ($dayMaxCount !== 0 && $emailCodeModel->getTodayCountByEmail($email) >= $dayMaxCount) {
            throw new \RuntimeException('发送失败，今日发送次数已达到最大限制');
        }

        // 验证发送间隔时间
        $interval      = get_config_value('messtime') ?: 0;
        $lastEmailCode = $emailCodeModel->getCodeByEmail($email, $type);
        if ($interval !== 0 && $lastEmailCode !== null && time() - $lastEmailCode['create_time'] < $interval) {
            throw new \RuntimeException("发送失败，{$interval}s内只能发送一次");
        }

        $code = create_sms_code();

        if ((int) send_email($email, $code) !== 1) {
            return false;
        }

        EmailCode::create([
            'email'    => $email,
            'type'     => $type,
            'sms_code' => $code,
            'ip'       => request()->ip(),
        ]);

        return true;
    }

    public function depositList()
    {
        $shop_id = session('shopsh_id');

        $list = Db::name('rz_pic')->where('shop_id', $shop_id)->field('apply_time,price,checked')->order('id desc')->paginate(20)
            ->each(function ($item) {
                $item['apply_time'] = date('Y-m-d H:i:s', $item['apply_time']);
                return $item;
            });

        $this->assign([
            'list'  => $list,
            'page'  => $list->render(),
            'pnum'  => input('page/d', 1),
            'query' => request()->param(),
        ]);
        return $this->fetch();
    }

    public function depositLog()
    {
        $shop_id = session('shopsh_id');

        $list = Db::name('shop_deposit_log')->where('shop_id', $shop_id)->field('amount,source,created_at')->order('id desc')->paginate(20)
            ->each(function ($item) {
                $item['source'] = lang($item['source']);
                return $item;
            });

        $this->assign([
            'list'  => $list,
            'page'  => $list->render(),
            'pnum'  => input('page/d', 1),
            'query' => request()->param(),
        ]);
        return $this->fetch();
    }
}