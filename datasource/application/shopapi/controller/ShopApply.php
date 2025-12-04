<?php

namespace app\shopapi\controller;

use app\common\model\EmailCode;
use app\Service\LockService;
use think\Db;
use think\Exception;

class ShopApply extends Common{

    //申请入驻
    public function apply(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_admin_id = $tokenRes['shop_admin_id'];
        }

        $data = input('post.');
        if ($data['apply_type'] == 1){
            $result = $this->validate($data,'ComapplyInfo.user');
        }else{
            $result = $this->validate($data,'ComapplyInfo.company');
        }
        if (true !== $result){
            datamsg(400, $result);
        }

        if(Db::name('apply_info')->where('shop_name',$data['shop_name'])->where('checked','in',[0,1])->count()>0){
            datamsg(400,'店铺名称已被使用');
        }
        if(Db::name('apply_info')->where('duty_number',$data['duty_number'])->where('checked','in',[0,1])->count()>0){
            datamsg(400,'税号已被使用');
        }


        //分类
        $cid = $data['cid'];
        $cates = Db::name('category')->where(['id'=>$cid,'pid'=>0,'is_show'=>1])->find();
        if(!$cates){
            return json(['status'=>0,'mess'=>'经营类目信息有误，申请失败']);
        }
        if ($data['apply_type'] == 1){
            $reg = '/^\d{12}$/';
            if(!preg_match($reg,$data['sfz_num'])){
                datamsg(400,'身份证号码应为12位数字');
            }
            //        if(Db::name('apply_info')->where('contacts',$data['contacts'])->where('checked','in',[0,1])->count()>0){
            //            datamsg(400,'联系人姓名已被使用');
            //        }
            // if(Db::name('apply_info')->where('telephone',$data['telephone'])->where('checked','in',[0,1])->count()>0){
            //     datamsg(400,'联系人电话已被使用');
            // }
            if(Db::name('apply_info')->where('sfz_num',$data['sfz_num'])->where('checked','in',[0,1])->count()>0){
                datamsg(400,'联系人身份证号码已被使用');
            }
            //个人入驻
            if (empty($data['contacts']) || empty($data['sfz_num']) ||empty($data['sfzz_pic']) ||empty($data['sfzb_pic'])){
                datamsg(400,'参数错误');
            }
        }else{
            //企业入驻
            if (empty($data['faren_name']) || empty($data['com_name']) || empty($data['fixed_phone']) || empty($data['zhizhao'])){
                datamsg(400,'参数错误');
            }
            if(Db::name('apply_info')->where('com_name',$data['com_name'])->where('checked','in',[0,1])->count()>0){
                datamsg(400,'公司名称已被使用');
            }
            if(Db::name('apply_info')->where('faren_name',$data['faren_name'])->where('checked','in',[0,1])->count()>0){
                datamsg(400,'法人姓名已被使用');
            }
            if(Db::name('apply_info')->where('fixed_phone',$data['fixed_phone'])->where('checked','in',[0,1])->count()>0){
                datamsg(400,'公司固定电话已被使用');
            }
        }

        $admin_info = Db::name('shop_admin')->where('id',$shop_admin_id)->find();

        // 启动事务
        Db::startTrans();
        try {
            if ($data['apply_type'] == 1){
                $apply_id = Db::name('apply_info')->insertGetId(array(
                    'shop_name'=>$data['shop_name'],
                    'logo'=>$data['logo'],
                    'apply_type'=>$data['apply_type'],
                    'contacts'=>$data['contacts'],
                    'telephone'=>$admin_info['phone'],
                    'sfz_num'=>$data['sfz_num'],
                    'sfzz_pic'=>$data['sfzz_pic'],
                    'sfzb_pic'=>$data['sfzb_pic'],
                    'apply_time'=>time(),
                    'user_id'=>$admin_info['user_id'],
                    'shop_admin_id'=>$shop_admin_id,
                    'duty_number'=>$data['duty_number'],
                    'invite_code'=>$admin_info['invite_code'],
                ));
            }else{
                $add=array(
                    'shop_name'=>$data['shop_name'],
                    'logo'=>$data['logo'],
                    'apply_type'=>$data['apply_type'],
                    'com_name'=>$data['com_name'],
                    'faren_name'=>$data['faren_name'],
                    'fixed_phone'=>$data['fixed_phone'],
                    'zhizhao'=>$data['zhizhao'],
//                    'zhizhao_two'=>$data['zhizhao_two'],
                    'apply_time'=>time(),
                    'user_id'=>$admin_info['user_id'],
                    'shop_admin_id'=>$shop_admin_id,
                    'duty_number'=>$data['duty_number'],
                    'invite_code'=>$admin_info['invite_code'],
                );
                if(!empty($data['zhizhao_two'])){
                    $add['zhizhao_two']=$data['zhizhao_two'];
                }
                $apply_id = Db::name('apply_info')->insertGetId($add);
            }

            //新增入驻申请分类
            Db::name('manage_apply')->insert(['cate_id'=>$cid,'apply_id'=>$apply_id,'apply_time'=>time()]);

            // 提交事务
            Db::commit();
            datamsg(200, '提交资料成功，请待审核');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '提交资料失败');
        }
    }

    //邮箱验证码认证
    public function check_email()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shop_admin_id = $tokenRes['shop_admin_id'];

        if (!input('post.email') || !input('post.code')) {
            datamsg(400, '邮箱或验证码不能为空');
        }
        $email = input('post.email');
        $code  = input('post.code');

        $checkSmsCode = (new EmailCode())->checkSmsCode($code, $email, 7);
        if($checkSmsCode['status'] == 400){
            datamsg(400,$checkSmsCode['mess']);
        }
        unset($checkSmsCode);

        $shop_admin = Db::name('shop_admin')
            ->where('id', $shop_admin_id)
            ->find();

        $member = Db::name('member')->where('email', $email)->find();
        if ($member !== null && (int)$member['shop_admin_id'] !== 0) {
            datamsg(400, '该邮箱已存在');
        }
        // 验证成功,创建普通用户
        // 启动事务
        Db::startTrans();
        try {
            if ($member === null) {
                $recode  = createMemberInviteCode();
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
                    'shop_admin_id' => $shop_admin_id,
                    'last_login_ip' => '',
                ]);

                //生成二维码图片
                Vendor('phpqrcode.phpqrcode');
                $object = new \QRcode();
                $imgrq  = date('Ymd', time());
                if (!is_dir("./uploads/memberqrcode/".$imgrq)) {
                    mkdir("./uploads/memberqrcode/".$imgrq);
                }
                $weburl = Db::name('config')
                    ->where('ca_id', 5)
                    ->where('ename', 'weburl')
                    ->field('value')
                    ->find();
                $url = $weburl['value']."/index/mobile/index.html?member_recode=".$recode;
                $imgfilepath = "./uploads/memberqrcode/".$imgrq."/qrcode_".$member_id.".jpg";
                $object->png($url, $imgfilepath, 'L', 10, 2);
                $imgurlfile = "uploads/memberqrcode/".$imgrq."/qrcode_".$member_id.".jpg";
                Db::name('member')->update([
                    'qrcodeurl'  => $imgurlfile,
                    'headimgurl' => url_format(''),
                    'id'         => $member_id,
                ]);

                Db::name('shop_admin')
                    ->where('id', $shop_admin_id)
                    ->update(['user_id' => $member_id]);
            } else {
                Db::name('member')
                    ->where('id', $member['id'])
                    ->update([
                        'shop_admin_id' => $shop_admin_id,
                        'country_code' => $shop_admin['country_code'],
                        'phone' => $shop_admin['phone'],
                    ]);
                Db::name('shop_admin')
                    ->where('id', $shop_admin_id)
                    ->update([
                        'user_id' => $member['id'],
                    ]);
            }

            // 提交事务
            Db::commit();
            datamsg(200, '成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '失败', ['error' => $e->getMessage()]);
        }
    }

    //缴纳金配置
    public function config(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        if (!input('post.type') || !in_array(input('post.type'),[1,2])){
            datamsg(400, '参数错误');
        }

        $data = Db::name('apply_config')->where('id',input('post.type'))->find();
        datamsg(200, '成功',$data);
    }

    //线上支付创建缴纳金订单
    public function order(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shop_admin_id = $tokenRes['shop_admin_id'];
        $type = input('post.type');
        $data = array(
            'shop_admin_id'=>$shop_admin_id,
            'addtime'=>time(),
        );
        $apply_info = Db::name('apply_info')
            ->where(['shop_admin_id'=>$shop_admin_id,'checked'=>1])
            ->order('id','DESC')
            ->find();
        if (empty($apply_info)){
            datamsg(400, '信息错误');
        }
        $contacts = $apply_info['apply_type'] == 1 ? $apply_info['contacts'] : $apply_info['faren_name'];
        $telephone = $apply_info['apply_type'] == 1 ? $apply_info['telephone'] : $apply_info['fixed_phone'];
        $data['contacts'] = $contacts;
        $data['telephone'] = $telephone;
        $data['shop_name'] = $apply_info['shop_name'];
        $data['apply_id'] = $apply_info['id'];
        if($type==1){
            //保证金
            $total_price = Db::name('apply_config')->where('id',1)->value('amount');
//            $data['state'] = 1;
            $data['type'] = 1;
        }else{
            //保证金
            $total_price = Db::name('apply_config')->where('id',2)->value('amount');
//            $data['state'] = 1;
            $data['type'] = 2;
        }
        $data['total_price'] = $total_price;
        $data['pay_time'] = time();

        do {
            $ordernumber = 'OR'.date('Ymd').substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
        } while (Db::name('rz_order')->where('ordernumber',$ordernumber)->count());
        $data['ordernumber'] = $ordernumber;

        Db::startTrans();
        try {
            Db::name('rz_order')->insert($data);
//            if($type==1){
//                Db::name('shop_admin')->where('id',$shop_admin_id)->update(['rz_pay'=>2,'rz_amount'=>$total_price]);
//            }elseif ($type==2){
//                Db::name('shop_admin')->where('id',$shop_admin_id)->update(['zy_pay'=>2,'zy_amount'=>$total_price]);
//            }
            Db::commit();
            //发起支付
            $payModel = new \app\common\controller\Pay();
            $res_pay = $payModel->createPay($ordernumber,$total_price,$shop_admin_id, 'https://m.muamau.com/my?name=MyAccount');
            if ($res_pay['code'] == '000' && !empty($res_pay['checkoutUrl'])){
                Db::commit();
                datamsg(200,'成功',['order_number'=>$ordernumber,'pay_url'=>$res_pay['checkoutUrl']]);
            }else{
                Db::rollback();
                datamsg(400,'失败',$res_pay);
            }
//            datamsg(200, '成功',['order_number'=>$ordernumber]);
        }catch (Exception $e){
            datamsg(400, '提交订单失败');
        }
    }

    //线下支付上传凭证
    public function prove(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shop_admin_id = $tokenRes['shop_admin_id'];

        if (!input('post.url')||!input('post.type')){
            datamsg(400, '参数错误');
        }

        $lock_key = 'shopApply:prove:'.$shop_admin_id;
        LockService::checkLock($lock_key, 6);

        $type = input('post.type');
        $amount = input('post.amount');
        $data = [];
        $data['url'] = input('post.url');
        $data['apply_time'] = time();
        $apply_info = Db::name('apply_info')
            ->where(['shop_admin_id'=>$shop_admin_id,'checked'=>1])
            ->order('id','DESC')
            ->find();
        $data['apply_id'] = $apply_info['id'];
        $data['shop_admin_id'] = $shop_admin_id;
        if($type==1){
            if (empty($apply_info)){
                datamsg(400, '信息错误');
            }
            $info = Db::name('rz_pic')
                ->where('apply_id',$apply_info['id'])
                ->order('id','DESC')
                ->find();
            if (!empty($info) && $info['checked'] == 1){
                datamsg(400, '信息错误');
            }
            $data['type'] = 1;
            //保证金
            $total_price = Db::name('apply_config')->where('id',1)->value('amount');
            $data['price'] = $total_price;
            $data['amount'] = $total_price;
            //添加申请
            $re = Db::name('rz_pic')->insert($data);
            Db::name('shop_admin')->where(['id'=>$shop_admin_id])->update(['rz_pay'=>1,'rz_amount'=>$total_price]);
        }else{
            $shop_id = Db::name('shop_admin')->where(['id'=>$shop_admin_id])->value('shop_id');
            if (!$shop_id){
                datamsg(400, '信息错误');
            }
            $shopInfo = Db::name('shops')->where(['id'=>$shop_id])->find();
            if (empty($shopInfo)){
                datamsg(400, '信息错误');
            }
//            $info = Db::name('rz_pic')
//                ->where('shop_admin_id',$shop_admin_id)
//                ->where('type',2)
//                ->order('id','DESC')
//                ->find();
//            if(!empty($info) && $info['checked'] == 1){
//                datamsg(400, '你已缴纳保证金');
//            }
            $data['type'] = 2;
            //保证金
//            $total_price = Db::name('apply_config')->where('id',2)->value('amount');
            $data['price'] = $amount;
            $data['amount'] = $amount;
            $data['shop_id'] = $shop_id;
            //添加申请
            $re = Db::name('rz_pic')->insert($data);
            Db::name('shop_admin')->where(['id'=>$shop_admin_id])->update(['zy_pay'=>1,'zy_amount'=>$amount]);
        }

        if ($re){
            datamsg(200, '成功');
        }else{
            datamsg(400, '失败');
        }
    }

    //获取分类
    public function category(){
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }

        $list = Db::name('category')
            ->field('id,cate_name')
            ->where(['pid'=>0,'is_show'=>1])
            ->order('sort asc')
            ->select();
        foreach ($list as $k=>$v){
            $list[$k]['cate_name'] = getCateLangName($v['id'],$this->langCode);
        }
        datamsg(200, '成功',$list);
    }

    public function depositList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shop_id = $tokenRes['shop_id'];

        $list = Db::name('rz_pic')->where('shop_id', $shop_id)->field('apply_time,price,checked')->order('id desc')->paginate(20)
            ->each(function ($item) {
                $item['apply_time'] = date('Y-m-d H:i:s', $item['apply_time']);
                return $item;
            });
        return datamsg(200, '成功', $list);
    }

    public function depositLog()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shop_id = $tokenRes['shop_id'];

        $list = Db::name('shop_deposit_log')->where('shop_id', $shop_id)->field('amount,source,created_at')->order('id desc')->paginate(20)
            ->each(function ($item) {
                $item['source'] = lang($item['source']);
                return $item;
            });
        return datamsg(200, '成功', $list);
    }
}
