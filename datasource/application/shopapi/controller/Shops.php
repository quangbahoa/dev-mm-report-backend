<?php

namespace app\shopapi\controller;

use app\common\model\EmailCode;
use app\common\model\SmsCode as SmsCodeModel;
use think\Db;
use function app\internal\moneyFormatAmounts;
use function app\internal\phoneNumberCreate;

class Shops extends Common{

    //店铺首页
    public function index(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        //个人信息
        $info = Db::name('shops')->alias('a')
            ->join('apply_info b','a.id=b.shop_id')
            ->field('a.shop_name,a.logo,b.apply_type')
            ->where('a.id',$shopId)
            ->find();

        //常规订单数量统计
        $where = ['shop_id'=>$shopId,'supplier_id'=>$shopId,'shouhou'=>0];
        $order['pay'] = Db::name('order')->where($where)->where('state',0)->where('order_status','<>',3)->count();//待付款
        $order['send'] = Db::name('order')->where($where)->where(['state'=>1,'fh_status'=>0])->count();//待发货
        $order['receive'] = Db::name('order')->where($where)->where(['state'=>1,'fh_status'=>1,'order_status'=>0])->count();//待收货
        $order['comment'] = Db::name('order')->where($where)->where(['state'=>1,'fh_status'=>1,'order_status'=>1,'ping'=>0])->count();//待评价
        //$order['sale'] = Db::name('order')->where(['shop_id'=>$shopId,'supplier_id'=>$shopId,'shouhou'=>1])->count();//售后
         //售后
        $order['sale'] = Db::name('order_after_sale')->alias('order_after_sale')
            ->join("order", "order.id=order_after_sale.order_id")->where(['order.shop_id' => $shopId, 'supplier_id' => $shopId, 'order_after_sale.status' => ['in', [1, 2, 5]], 'order_after_sale.goods_type' => 1])->count();

        //采购订单数量统计purchase
        $where['supplier_id'] = 0;
        $purchase['pay'] = Db::name('order')->where($where)->where('state',0)->where('order_status','<>',3)->count();//待付款
        $purchase['send'] = Db::name('order')->where($where)->where(['state'=>1,'fh_status'=>0])->count();//待发货
        $purchase['receive'] = Db::name('order')->where($where)->where(['state'=>1,'fh_status'=>1,'order_status'=>0])->count();//待收货
        $purchase['comment'] = Db::name('order')->where($where)->where(['state'=>1,'fh_status'=>1,'order_status'=>1,'ping'=>0])->count();//待评价
        //$purchase['sale'] = Db::name('order')->where(['shop_id'=>$shopId,'supplier_id'=>0,'shouhou'=>1])->count();//售后
        $purchase['sale'] = Db::name('order_after_sale')->alias('order_after_sale')
            ->join("order", "order.id=order_after_sale.order_id")->where(['order.shop_id' => $shopId, 'supplier_id' => 0, 'order_after_sale.status' => ['in', [1, 2, 5]], 'order_after_sale.goods_type' => 2])->count();

        //首页banner
        $info['banner'] = Db::name('ad')->where('cate_id',12)->where(['is_on'=>1])->find();
        $info['message_num'] = Db::name('leave_message')->where('shop_id',$shopId)->where(['reply_time'=>0])->count();

        datamsg(200,'成功',set_lang(['info'=>$info,'order'=>$order,'purchase'=>$purchase]));
    }

    //账户信息
    public function member(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.type') || !in_array(input('post.type'),[1,2])){
            datamsg(400,'参数错误');
        }

        $type = input('post.type');//1,获取数据;2,编辑
        $shop_info = Db::name('shop_admin')->where('shop_id',$shopId)->find();
        if ($type == 1){
            $info = Db::name('member')
                ->field('headimgurl,user_name,sex,birth,phone,email,country_code')
                ->where('id',$shop_info['user_id'])
                ->find();
            datamsg(200,'成功',set_lang($info));
        }else{
            if (input('post.headimgurl')){
                $data['headimgurl'] = input('post.headimgurl');
            }
            if (input('post.user_name')){
                $data['user_name'] = input('post.user_name');
            }
            if (input('post.sex')){
                $data['sex'] = input('post.sex');
            }
            if (input('post.birth')){
                $data['birth'] = input('post.birth');
            }
            Db::name('member')->where('id',$shop_info['user_id'])->update($data);
            datamsg(200,'成功');
        }
    }

    //验证账号(短信验证码)
    public function update_mobile(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_admin_id = $tokenRes['shop_admin_id'];
        }

        if(!input('post.code')){
            datamsg(400,'验证码不能为空');
        }
        $code = input('post.code');

        $phone = Db::name('shop_admin')->where('id',$shop_admin_id)->value('phone');

        $smsCodeModel = new SmsCodeModel();
        $result = $smsCodeModel->checkSmsCode($code,$phone,4);
        if ($result['status'] != 200){
            datamsg(400,$result['mess']);
        }
        datamsg(200,'成功');
    }

    //修改邮箱
    public function email()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shop_admin_id = $tokenRes['shop_admin_id'];

        $validate = validate('ShopsEmail');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $email = trim((string) input('post.email'));
        $code  = trim((string) input('post.code'));

        $checkSmsCode = (new EmailCode())->checkSmsCode($code, $email, 8);
        if ($checkSmsCode['status'] === 400) {
            datamsg(400, $checkSmsCode['mess']);
        }
        unset($checkSmsCode);

        if (Db::name('member')->where('email', $email)->count() > 0) {
            datamsg(400, '该邮箱已存在');
        }

        // 更新关联用户邮箱
        try {
            Db::name('member')->where('shop_admin_id', $shop_admin_id)->update([
                'email' => $email,
            ]);

            datamsg(200, '成功');
        } catch (\Exception $e) {
            datamsg(400, '失败');
        }
    }

    //修改手机号
    public function mobile()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shop_admin_id = $tokenRes['shop_admin_id'];

        $validate = validate('ShopsMobile');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $country_code = (string)input('post.country_code');
        $phone = trim((string) input('post.phone'));
        $code  = trim((string) input('post.code'));

        try {
            $phone = phoneNumberCreate($phone)->number();
        } catch (\Exception $e) {
            datamsg(400, '手机号码格式错误');
        }

        $result = (new SmsCodeModel())->checkSmsCode($code, $phone, 5);
        if ($result['status'] !== 200) {
            datamsg(400, $result['mess']);
        }
        unset($result);

        if (Db::name('shop_admin')->where('phone', $phone)->count() > 0) {
            datamsg(400, '手机号已存在');
        }

        // 判断是否已经绑定 进货平台
        $user = Db::name('user')->where('shop_admin_id', $shop_admin_id)->find();
        if (
            $user !== null
            && Db::name('user')->where('shop_admin_id', '<>', $shop_admin_id)->where('phone', $phone)->count() > 0
        ) {
            datamsg(400, '手机号已存在');
        }

        // 启动事物
        Db::startTrans();
        try {
            // 更改手机端需要多端同步
            // 更新商家账户
            Db::name('shop_admin')->where('id', $shop_admin_id)->update(['country_code' => $country_code, 'phone' => $phone]);
            // 更新买家账户
            Db::name('member')->where('shop_admin_id', $shop_admin_id)->update(['country_code' => $country_code, 'phone' => $phone]);
            // 更新进货平台账户
            if ($user !== null) {
                Db::name('user')->where('id', $user['id'])->update(['country_code' => $country_code, 'phone' => $phone]);
            }

            // 提交事务
            Db::commit();

            datamsg(200, '成功');
        } catch (\Exception $e) {
            Db::rollback();

            datamsg(400, '失败');
        }
    }

    //更改密码/支付密码
    public function password()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shop_admin_id = $tokenRes['shop_admin_id'];

        $validate = validate('ShopsPassword');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $type          = (int) input('post.type');

        if ($type === 1) {
            // 更改密码
            $password = trim((string) input('post.password'));
            try {
                Db::name('shop_admin')->where('id', $shop_admin_id)->update([
                    'password' => md5($password),
                ]);
                datamsg(200, '成功');
            } catch (\Exception $e) {
                datamsg(400, '失败');
            }
        }

        if ($type === 2) {
            // 更改支付密码
            $paypwd = trim((string) input('post.password'));
            try {
                Db::name('shop_admin')->where('id', $shop_admin_id)->update([
                    'paypwd' => md5($paypwd),
                ]);
                datamsg(200, '成功');
            } catch (\Exception $e) {
                datamsg(400, '失败');
            }
        }
        datamsg(400, '失败');
    }

    //申请关店
    public function close(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.type') || !in_array(input('post.type'),[1,2])){
            datamsg(400,'参数错误');
        }
        $type = input('post.type');

        //查询关店条件是否满足
        $last_time = strtotime('-7 days');//7天前时间
        $last_month = strtotime('-1 month');//1个月前时间

        $add_time = Db::name('shops')->where('id',$shopId)->value('addtime');
        $re = Db::name('order')
            ->where('finish_time',0)
            ->whereOr('finish_time','>',$last_time)
            ->find();
        $day = $add_time < $last_month ? 1 : 0;
        $order = $re == null ? 1 : 0;

        if ($type == 1){
            datamsg(200, '成功',['day'=>$day,'order'=>$order]);
        }else{
            if ($day != 1 || $order != 1){
                datamsg(400, '条件不足');
            }
            //申请关闭店铺
            $re = Db::name('shops')->where('id',$shopId)->update([
                'normal_time'=>time()
            ]);

            if ($re){
                datamsg(200, '成功');
            }else{
                datamsg(400, '失败');
            }
        }
    }

    //数据统计
    public function count(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $today = date('Y-m-d');
        $yesterday = date("Y-m-d", strtotime("-1 day"));
        $today_start = strtotime(date('Y-m-d 00:00:00'));
        $today_end = strtotime(date('Y-m-d 23:59:59'));
        $yesterday_start = strtotime(date("Y-m-d 00:00:00", strtotime("-1 day")));
        $yesterday_end = strtotime(date("Y-m-d 23:59:59", strtotime("-1 day")));
        $week_start = mktime(0, 0 , 0,date("m"),date("d")-date("N")+1,date("Y"));
        $week_end = mktime(23,59,59,date("m"),date("d")-date("N")+7,date("Y"));
        $month_start = strtotime(date('Y-m-01 00:00:00'));
        $month_end = strtotime(date('Y-m-t 23:59:59'));

        //今日访客数
        $data['today_browse'] = Db::name('browse_records')->where(['shop_id'=>$shopId,'date'=>$today])->count();
        //今日订单数
        $data['today_order'] = Db::name('order')
            //->where(['shop_id'=>$shopId,'state'=>1,'shouhou'=>0])
            ->where(['shop_id'=>$shopId,'state'=>1])
            ->whereBetween('pay_time',[$today_start,$today_end])
            ->count();
        //今日成交额
        $data['today_money'] = Db::name('order')
            //->where(['shop_id'=>$shopId,'state'=>1,'shouhou'=>0])
            ->where(['shop_id'=>$shopId,'state'=>1])
            ->whereBetween('pay_time',[$today_start,$today_end])
            ->sum('total_price');

        //昨日访客数
        $data['yesterday_browse'] = Db::name('browse_records')->where(['shop_id'=>$shopId,'date'=>$yesterday])->count();
        //昨日订单数
        $data['yesterday_order'] = Db::name('order')
            //->where(['shop_id'=>$shopId,'state'=>1,'shouhou'=>0])
            ->where(['shop_id'=>$shopId,'state'=>1])
            ->whereBetween('pay_time',[$yesterday_start,$yesterday_end])
            ->count();
        //昨日成交额
        $data['yesterday_money'] = Db::name('order')
            //->where(['shop_id'=>$shopId,'state'=>1,'shouhou'=>0])
            ->where(['shop_id'=>$shopId,'state'=>1])
            ->whereBetween('pay_time',[$yesterday_start,$yesterday_end])
            ->sum('total_price');

        //本周访客数
        $data['week_browse'] = Db::name('browse_records')->where('shop_id',$shopId)
            ->whereBetween('time',[$week_start,$week_end])
            ->count();
        //本周订单数
        $data['week_order'] = Db::name('order')
            //->where(['shop_id'=>$shopId,'state'=>1,'shouhou'=>0])
            ->where(['shop_id'=>$shopId,'state'=>1])
            ->whereBetween('pay_time',[$week_start,$week_end])
            ->count();
        //本周成交额
        $data['week_money'] = Db::name('order')
            //->where(['shop_id'=>$shopId,'state'=>1,'shouhou'=>0])
            ->where(['shop_id'=>$shopId,'state'=>1])
            ->whereBetween('pay_time',[$week_start,$week_end])
            ->sum('total_price');
        //本周销售商品数量
        $data['week_goods'] = Db::name('order')->alias('a')
            ->join('order_goods b','a.id = b.order_id','LEFT')
            //->where(['a.shop_id'=>$shopId,'a.state'=>1,'a.shouhou'=>0])
            ->where(['a.shop_id'=>$shopId,'a.state'=>1])
            ->whereBetween('a.pay_time',[$week_start,$week_end])
            ->sum('b.goods_num');

        //本月访客数
        $data['month_browse'] = Db::name('browse_records')->where('shop_id',$shopId)
            ->whereBetween('time',[$month_start,$month_end])
            ->count();
        //本月订单数
        $data['month_order'] = Db::name('order')
            //->where(['shop_id'=>$shopId,'state'=>1,'shouhou'=>0])
            ->where(['shop_id'=>$shopId,'state'=>1])
            ->whereBetween('pay_time',[$month_start,$month_end])
            ->count();
        //本月成交额
        $data['month_money'] = Db::name('order')
            //->where(['shop_id'=>$shopId,'state'=>1,'shouhou'=>0])
            ->where(['shop_id'=>$shopId,'state'=>1])
            ->whereBetween('pay_time',[$month_start,$month_end])
            ->sum('total_price');
        //本月销售商品数量
        $data['month_goods'] = Db::name('order')->alias('a')
            ->join('order_goods b','a.id = b.order_id','LEFT')
            //->where(['a.shop_id'=>$shopId,'a.state'=>1,'a.shouhou'=>0])
            ->where(['a.shop_id'=>$shopId,'a.state'=>1])
            ->whereBetween('a.pay_time',[$month_start,$month_end])
            ->sum('b.goods_num');

        // 金额格式化
        $data = array_merge($data, moneyFormatAmounts(
            array_intersect_key($data, array_flip(['today_money', 'yesterday_money', 'week_money', 'month_money']))
        ));

        datamsg(200,'成功',$data);
    }

    //保证金状态查询
    public function check(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $shop_admin_id = $tokenRes['shop_admin_id'];

        $shop_admin_data = Db::name('shop_admin')->where(['id'=>$shop_admin_id])->find();
        // 判定商家入驻保证金
        if($shop_admin_data['rz_pay']==2){ // 入驻保证金已缴纳
            //商家已经缴纳的入驻保证金
            $rz_price = $shop_admin_data['rz_amount'];
            $rz_status = 1;
        }else{
            $rz_config = Db::name('apply_config')->where(['id'=>1,'status'=>1])->value('amount')?:0;
            if($rz_config==0){
                // if($shop_admin_data['rz_pay']==0){
                //     $apply = Db::name('apply_info')->where('shop_admin_id',$shop_admin_id)->order('id','desc')->find();
                //     $shop_service_rate = Db::name('config')->where('ename','shop_service_rate')->value('value');
                //     //添加店铺信息
                //     $shop_id = Db::name('shops')->insertGetId([
                //         'shop_name'=>$apply['shop_name'],
                //         'duty_number'=>$apply['duty_number'],
                //         'recode'=>createShopInviteCode(), // 生成店铺邀请码
                //         'contacts'=>$apply['apply_type'] == 1 ? $apply['contacts'] : $apply['faren_name'],
                //         'telephone'=>$apply['apply_type'] == 1 ? $apply['telephone'] : $apply['fixed_phone'],
                //         'logo'=>$apply['logo'],
                //         'goods_fen'=>5,
                //         'fw_fen'=>5,
                //         'wuliu_fen'=>5,
                //         'zonghe_fen'=>5,
                //         'shop_leixing'=>2,
                //         'addtime'=>time(),
                //         'service_rate'=>$shop_service_rate,
                //     ]);
                //     if($apply['invite_code']){
                //         $invite_shops = Db::name('shops')->where(['recode'=>$apply['invite_code']])->find();
                //         if($invite_shops){
                //             Db::name('shop_recommend')->insert([
                //                 'shop_id' => $shop_id,
                //                 'pid' => $invite_shops['id'],
                //                 'add_time' => time(),
                //             ]);
                //         }
                //     }
                //     //添加商家经营分类
                //     $cate_id = Db::name('manage_apply')->where('apply_id',$apply['id'])->value('cate_id');
                //     $categories = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();
                //     $cateIds  = get_all_child($categories, $cate_id);
                //     $cateIds[] = $cate_id;
                //     foreach ($cateIds as $cateId){
                //         Db::name('shop_management')->insert(array('shop_id'=>$shop_id,'cate_id'=>$cateId));
                //     }
                //     //添加店铺钱包
                //     Db::name('shop_wallet')->insert(['shop_id'=>$shop_id]);
                //     //更新账号关联店铺id
                //     Db::name('shop_admin')->where('id',$apply['shop_admin_id'])->update(['shop_id'=>$shop_id,'rz_pay'=>2,'rz_amount'=>0]);
                //     Db::name('member')->where('id',$apply['user_id'])->update(['shop_id'=>$shop_id]);
                // }
                $rz_price = $shop_admin_data['rz_amount'];
                $rz_status = 1;
            }else{
                //商家已经缴纳的入驻保证金
                $rz_price = Db::name('rz_order')->where(['shop_admin_id'=>$shop_admin_id,'state'=>1,'type'=>1])->value('total_price');
                if (empty($rz_price)){
                    $rz_price = Db::name('rz_pic')->where(['shop_admin_id'=>$shop_admin_id,'checked'=>1,'type'=>1])->value('price');
                }
                if (empty($rz_price)){//线上线下都没查到情况下,已缴纳金额则为0
                    $rz_price = 0;
                }
                $rz_status = $rz_price > 0 ? 1 : 0;
                $rz_price  = $rz_price > 0 ? $rz_price : $rz_config;
            }
        }

        $zy_config = Db::name('apply_config')->where(['id'=>2,'status'=>1])->value('amount')?:0;
        //商家已缴纳的自营保证金
        $zy_price = Db::name('rz_order')->where(['shop_admin_id'=>$shop_admin_id,'state'=>1,'type'=>2])->value('total_price');
        if (empty($zy_price)){
            $zy_price = Db::name('rz_pic')->where(['shop_admin_id'=>$shop_admin_id,'checked'=>1,'type'=>2])->sum('amount');
        }
        if (empty($zy_price)){//线上线下都没查到情况下,已缴纳金额则为0
            $zy_price = 0;
        }
        // 判定商家自营保证金
        if($shop_admin_data['zy_pay']==2){
//            $zy_price = $shop_admin_data['zy_amount'];
            $zy_status = 1;
        }else{
            $zy_price = $zy_price > 0 ? $zy_price : $zy_config;
            $zy_status = $zy_config == 0 ? 1 : 0;
        }

        $data = [
            ['type' => 1, 'price' => $rz_price, 'status' => $rz_status],
            ['type' => 2, 'price' => $zy_price, 'status' => $zy_status],
        ];
        datamsg(200,'成功',$data);
    }

    public function shopAdmin(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $shop_info = Db::name('shop_admin')->where('shop_id',$shopId)->find();
        datamsg(200,'成功',set_lang($shop_info));
    }
}
