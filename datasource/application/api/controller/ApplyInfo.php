<?php

namespace app\api\controller;

use app\common\model\SmsCode as SmsCodeModel;
use think\Db;
use think\Exception;

class ApplyInfo extends Common
{

    /**
     * 检查入驻状态
     * status：0未认证手机号，1未申请，2待审核，3已通过，4已拒绝
     * @return \think\response\Json|void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function check()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            return json($tokenRes);
        }
        $userId = $tokenRes['user_id'];

        $shop_admin_id = Db::name('shop_admin')
            ->where('user_id', $userId)
            ->value('id');

        if ($shop_admin_id !== null) {
            // 最新一条申请记录
            $info = Db::name('apply_info')
                ->where('user_id', $userId)
                ->order('id', 'desc')
                ->find();

            if ($info === null) {
                datamsg(200, '成功', ['status' => 1, 'msg' => '']);
            }

            switch ($info['checked']) {
                case 0: // 待审核
                    datamsg(200, '成功', ['status' => 2, 'msg' => '']);
                    break;
                case 1: // 已通过
                    datamsg(200, '成功', ['status' => 3, 'msg' => '']);
                    break;
                case 2: // 已拒绝
                    datamsg(200, '成功', ['status' => 4, 'msg' => $info['remarks']]);
                    break;
            }
        }

        $country_code = Db::name('member')
            ->where('id', (int) $userId)
            ->value('country_code');

        datamsg(200, '成功', [
            'status'       => 0,
            'msg'          => '',
            'country_code' => $country_code,
            'phone'        => '',
        ]);
    }

    /**
     * 提交开店入驻资料
     * @param $apply_type，类型：1个人，2企业
     * @param $cate_id，经营类目ID
     * @param $shop_name，店铺名称
     * @param $logo，店铺logo
     * @param $contacts，店铺联系人姓名
     * @param $sfz_num，身份证号码
     * @param $sfzz_pic，身份证正面
     * @param $sfzb_pic，身份证反面
     * @param $com_name，公司名称
     * @param $faren_name，法人名称
     * @param $fixed_phone，公司固定电话
     * @param $zhizhao，营业执照图片
     * @param $zhizhao_two，营业执照图片
     * @return \think\response\Json|void
     */
    public function applyShop()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            return json($tokenRes);
        }
        $userId = $tokenRes['user_id'];

        // 参数验证
        $validate = validate('ApplyInfoApplyShop');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);
        if ((string) input('post.invite_code') !== '') {
            if (Db::name('shops')
                    ->where('recode', (string) input('post.invite_code'))
                    ->count() === 0
            ) {
                datamsg(400, '邀请码错误');
            }
        }

        if (Db::name('apply_info')
                ->where('shop_name', (string) input('post.shop_name'))
                ->where('checked', 'in', [0, 1])
                ->count() > 0
        ) {
            datamsg(400, '店铺名称已被使用');
        }

        if (Db::name('apply_info')
                ->where('duty_number', (string) input('post.duty_number'))
                ->where('checked', 'in', [0, 1])
                ->count() > 0
        ) {
            datamsg(400, '税号已被使用');
        }
        $data['user_id']     = $userId;
        $data['shop_name']   = (string) input('post.shop_name');
        $data['logo']        = (string) input('post.logo');
        $data['duty_number'] = (string) input('post.duty_number');
        $data['invite_code'] = (string) input('post.invite_code');

        if ((int) input('post.apply_type') === 1) { // 个人入驻
            if (Db::name('apply_info')
                    ->where('sfz_num', (string) input('post.sfz_num'))
                    ->where('checked', 'in', [0, 1])
                    ->count() > 0
            ) {
                datamsg(400, '联系人身份证号码已被使用');
            }
            $data['apply_type'] = 1;
            $data['contacts']   = (string) input('post.contacts');
            $data['sfz_num']    = (string) input('post.sfz_num');
            $data['sfzz_pic']   = (string) input('post.sfzz_pic');
            $data['sfzb_pic']   = (string) input('post.sfzb_pic');
            $data['telephone']  = (string) Db::name('shop_admin')
                ->where('user_id', $userId)
                ->value('phone');
        } else { // 企业入驻
            if (Db::name('apply_info')
                    ->where('com_name', (string) input('post.com_name'))
                    ->where('checked', 'in', [0, 1])
                    ->count() > 0
            ) {
                datamsg(400, '公司名称已被使用');
            }

            if (Db::name('apply_info')
                    ->where('faren_name', (string) input('post.faren_name'))
                    ->where('checked', 'in', [0, 1])
                    ->count() > 0
            ) {
                datamsg(400, '法人姓名已被使用');
            }

            if (Db::name('apply_info')
                    ->where('fixed_phone', (string) input('post.fixed_phone'))
                    ->where('checked', 'in', [0, 1])
                    ->count() > 0
            ) {
                datamsg(400, '公司固定电话已被使用');
            }
            $data['apply_type']  = 2;
            $data['com_name']    = (string) input('post.com_name');
            $data['faren_name']  = (string) input('post.faren_name');
            $data['fixed_phone'] = (string) input('post.fixed_phone');
            $data['zhizhao']     = (string) input('post.zhizhao');
            if(!empty(input('post.zhizhao_two'))){
                $data['zhizhao_two'] = (string) input('post.zhizhao_two');
            }
        }

        $data['apply_time']    = time();
        $data['shop_admin_id'] = Db::name('shop_admin')
            ->where('user_id', (int) $userId)
            ->value('id');

        // 启动事务
        Db::startTrans();
        try {
            // 增加申请记录
            $id = Db::name('apply_info')->insertGetId($data);

            // 增加入驻申请类目记录
            Db::name('manage_apply')->insert([
                'cate_id'    => (int) input('post.cate_id'),
                'apply_id'   => $id,
                'apply_time' => time(),
            ]);
            if(!empty(input('post.password'))){
                $member = Db::name('member')
                    ->where('id', (int)$userId)
                    ->field('id,user_name,phone,password')
                    ->find();
                //第三方登录需要密码
                if (empty($member['password'])  || $member['password'] == pwdEncrypt('ARYIypB3x7MRVTZaisaHNQDCjEuU9ZMj')) {
                    Db::name('member')->where('id', (int)$userId)->update(['password'=>trim(input('post.password'))]);
                }
            }

            // 提交事务
            Db::commit();
            datamsg(200, '提交资料成功，请待审核');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '操作失败，请重试', array('status' => $e->getMessage()));
        }
    }

    /**
     * 获取经营类目
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getcates()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $list = Db::name('category')
            ->where('pid', 0)
            ->where('is_show', 1)
            ->field('id,cate_name')
            ->order('sort asc')
            ->select();
        foreach ($list as &$item) {
            $item['cate_name'] = $this->getCategoryLangName($item['id'], $this->langCode);;
        }
        datamsg(200, '获取经营类目信息成功', set_lang($list));
    }

    /**
     * 手机号认证
     * @param $country_code，国别码
     * @param $phone，手机号
     * @param $code，验证码
     * @return void
     */
    public function authPhone()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $userId = $tokenRes['user_id'];

        // 防止重复认证，一个用户只能生成一条 shop_admin
        if (Db::name('shop_admin')->where('user_id', (int) $userId)->count() > 0) {
            datamsg(400, '请求方式不正确');
        }

        // 参数验证
        $validate = validate('ApplyInfoAuthPhone');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $country_code = input('post.country_code');
        $phone        = (string) input('post.phone');
        $code         = (string) input('post.code');
        $phoneCheck = phoneCheck($phone, $country_code);
        if($phoneCheck===false){
            datamsg(400, lang("电话号码格式错误"), array('status' => 400));
        }else{
            $phone = $phoneCheck;
        }
        $result = (new SmsCodeModel())->checkSmsCode($code, $phone, 11);
        if ($result['status'] != 200) {
            datamsg(400, $result['mess']);
        }
        unset($result);

        if (Db::name('shop_admin')->where('country_code', $country_code)->where('phone', $phone)->count() > 0) {
            datamsg(400, '手机号已被使用');
        }

        Db::startTrans();
        try {

            $member        = Db::name('member')->where('id', (int) $userId)->find();
            $shop_admin_id = Db::name('shop_admin')
                ->insertGetId([
                    'country_code' => $country_code,
                    'phone'        => $phone,
                    'password'     => $member['password'],
                    'user_id'      => $userId,
                    'addtime'      => time(),
                ]);

            Db::name('member')
                ->where(['id' => $userId])
                ->update([
                    'country_code'  => $country_code,
                    'phone'         => $phone,
                    'shop_admin_id' => $shop_admin_id,
                ]);
            Db::commit();
            datamsg(200, '操作成功');
        } catch (Exception $e) {
            Db::rollback();
            datamsg(400, '操作失败');
        }
    }
}
