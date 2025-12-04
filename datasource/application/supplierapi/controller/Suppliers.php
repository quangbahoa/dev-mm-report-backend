<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use app\common\model\SmsCode as SmsCodeModel;
use think\Db;

class Suppliers extends Common
{

    //获取店铺基本信息
    public function getSupplierInfo(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){ // 400返回错误描述
            datamsg(400,$tokenRes['mess']);
        }else{ // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }
        $webconfig = $this->webconfig;
        $shops = Db::name('supplier')->alias('a')->field('a.*,b.industry_name,b.remind,c.pro_name,d.city_name,u.area_name')->join('sp_industry b','a.indus_id = b.id','LEFT')->join('sp_province c','a.pro_id = c.id','LEFT')->join('sp_city d','a.city_id = d.id','LEFT')->join('sp_area u','a.area_id = u.id','LEFT')->where('a.id',$supplierId)->where('a.open_status',1)->find();
        $shops['logo'] = url_format($shops['logo'],$webconfig['weburl']);


        $shops['is_shoplevel_plugin'] = 0;
        $shops['shoplevel_name'] = "默认等级";
        $shoplevel_plugin = Db::name("plugin")->where(["name"=>"shoplevel","status"=>1,"isclose"=>1])->find();
        if($shoplevel_plugin){
            $shops['is_shoplevel_plugin'] = 1;
            $shoplevel_name = Db::name("plugin_shoplevel_user")->where(["shop_id"=>$supplierId,"status"=>1])->order("shoplevel_id","DESC")->limit(1)->value("level_name");
            $shops['shoplevel_name'] = $shoplevel_name ? $shoplevel_name : "默认等级";
        }


        datamsg(200, '获取店铺基本信息成功', $shops);


    }
    //获取商家详情接口
    public function getSupplierDetail(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){ // 400返回错误描述
            datamsg(400,$tokenRes['mess']);
        }else{ // 成功则返回$userId
            $userId = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }


//        $token = input('post.token');
//        $userId = Db::name('member_token')->where('token', $token)->value('user_id');
//        if(!input('post.shop_id')){
//            datamsg(400, '缺少商家参数',array('status'=>400));
//        }

//        $supplierId = input('post.shop_id');

        $shops = Db::name('supplier')->where('id',$supplierId)->where('open_status',1)->field('id,supplier_name,logo,praise_lv,deal_num,settlement_date,supplier_desc')->find();
        if(!$shops){
            datamsg(400, '找不到相关商家信息',array('status'=>400));
        }

        $shops['shop_token'] = '';
        $member_shops = Db::name('member')->where('shop_id',$supplierId)->field('id')->find();
        if($member_shops){
            $shoptoken_infos = Db::name('member_token')->where('user_id',$member_shops['id'])->field('token')->find();
            if($shoptoken_infos){
                $shops['shop_token'] = $shoptoken_infos['token'];
            }
        }

        $webconfig = $this->webconfig;

        $shops['logo'] = url_format($shops['logo'],$webconfig['weburl'],'?imageMogr2/thumbnail/300x300');    //店铺logo 还是沿用以前的上传图片的logo

        if($userId){
            $colls = Db::name('coll_shops')->where('user_id',$userId)->where('shop_id',$supplierId)->find();
            if($colls){
                $shops['coll_shops'] = 1;
            }else{
                $shops['coll_shops'] = 0;
            }
        }else{
            $shops['coll_shops'] = 0;
        }

        //优惠券
        $couponres = Db::name('coupon')->where('shop_id',$supplierId)->where('start_time','elt',time())->where('end_time','gt',time()-3600*24)->where('onsale',1)->field('id,man_price,dec_price,start_time,end_time,shop_id')->order('man_price asc')->select();
        foreach($couponres as $kpu => $vpu){
            $couponres[$kpu]['start_time'] = date('m-d',$vpu['start_time']);
            $couponres[$kpu]['end_time'] = date('m-d',$vpu['end_time']);
            $member_coupons = Db::name('member_coupon')->where('user_id',$userId)->where('coupon_id',$vpu['id'])->where('shop_id',$vpu['shop_id'])->find();
            if($member_coupons){
                $couponres[$kpu]['have'] = 1;
            }else{
                $couponres[$kpu]['have'] = 0;
            }
        }

        //商品活动信息
        $promotionres = Db::name('promotion')->where('shop_id',$supplierId)->where('is_show',1)->where('recommend',1)->where('start_time','elt',time())->where('end_time','gt',time())->field('id,pic_url,info_id,shop_id')->select();
        if($promotionres){
            foreach ($promotionres as $k3 => $v3){
                $promotionres[$k3]['pic_url'] = url_format($v3['pic_url'],$webconfig['weburl']);
                $info_id = explode(',', $v3['info_id']);
                $promotionres[$k3]['goods_id'] = $info_id[0];
            }
        }
        //今日促销
        $rushres = Db::name('seckill')->where('shop_id',$supplierId)->where('checked',1)->where('is_show',1)->where('start_time','elt',time())->where('end_time','gt',time())->distinct(true)->field('goods_id')->order('apply_time desc')->select();
        $groupres = Db::name('group_buy')->where('shop_id',$supplierId)->where('checked',1)->where('is_show',1)->where('start_time','elt',time())->where('end_time','gt',time())->distinct(true)->field('goods_id')->order('apply_time asc')->select();
        $assembleres = Db::name('assemble')->where('shop_id',$supplierId)->where('checked',1)->where('is_show',1)->where('start_time','elt',time())->where('end_time','gt',time())->distinct(true)->field('goods_id')->order('apply_time asc')->select();

        $rusharr = array();
        if($rushres){
            foreach ($rushres as $v){
                $rusharr[] = $v['goods_id'];
            }
        }
        if($rusharr){
            $rusharr = array_unique($rusharr);
        }

        $grouparr = array();
        if($groupres){
            foreach ($groupres as $v2){
                $grouparr[] = $v2['goods_id'];
            }
        }
        if($grouparr){
            $grouparr = array_unique($grouparr);
        }

        $assemarr = array();
        if($assembleres){
            foreach ($assembleres as $v2){
                $assemarr[] = $v2['goods_id'];
            }
        }
        if($assemarr){
            $assemarr = array_unique($assemarr);
        }

        $cuxiaohd = array_merge($rusharr,$grouparr,$assemarr);

        $shopcomwz = array();

        $shop_customs = Db::name('shop_custom')->where('shop_id',$supplierId)->where('type',1)->field('info_id')->find();
        if($shop_customs){
            $shopcomwz = explode(',', $shop_customs['info_id']);
            $cuxiaoarr = array_merge($cuxiaohd,$shopcomwz);
        }else{
            $cuxiaoarr = $cuxiaohd;
        }

        $cxgoodres = array();

        if($cuxiaoarr){
            $cuxiaoarr = array_unique($cuxiaoarr);
            $cuxiaoarr = implode(',', $cuxiaoarr);
            $cxgoodres = Db::name('goods')->where('id','in',$cuxiaoarr)->where('shop_id',$supplierId)->where('onsale',1)->field('id,goods_name,thumb_url,min_price,zs_price,leixing,shop_id')->order('zonghe_lv desc,id asc')->select();

            if($cxgoodres){
                foreach ($cxgoodres as $k =>$v){
                    $cxgoodres[$k]['thumb_url'] = $webconfig['weburl'].'/'.$v['thumb_url'];
                    $cxgoodres[$k]['coupon'] = 0;

                    //优惠券
                    $coupons = Db::name('coupon')->where('shop_id',$v['shop_id'])->where('start_time','elt',time())->where('end_time','gt',time()-3600*24)->where('onsale',1)->find();
                    if($coupons){
                        $cxgoodres[$k]['coupon'] = 1;
                    }
                }
            }
        }

        //结算日期
        $jsday = $shops['settlement_date'];

        //结算率
        $service_rate = $shops['service_rate'];

        //起始时间
        //当前年月
        $data = date("Y-m");
        //上个月
        $last_month = date('Y-m',strtotime('last month'));

        $starttime = strtotime($last_month.'-'.$jsday);
        $endtime = strtotime($data.'-'.$jsday);

        if($endtime < time()){//结束日期小于当前日期,改变开始日期未结束日期,结束日期加下个月
            $starttime = $endtime;
            $last_month = date('Y-m',strtotime('+1 month'));
            $endtime = strtotime($last_month.'-'.$jsday);
        }

        $wheretime = array('a.shop_id'=>$supplierId,'a.is_show'=>1);
        $sorttime = array('a.addtime'=>'desc','a.id'=>'desc');

        $wheretime0 = array('shop_id'=>$supplierId,'apply_status'=>3);
        $wheretime1['apply_time'] = array('egt',$starttime);// >=
        $wheretime1['apply_time'] = array('elt',$endtime);// <=
        $sorttime1 = array('apply_time'=>'desc');

        //收益金额
        $profits = Db::name('wallet')->where('user_id',$userId)->find();

        //已结算
        $tixian = Db::name('detail')->where(['user_id'=>$userId,'zc_type'=>1])->sum('price');

        //订单金额
        $ordermoneytotal = Db::name('order')->alias('a')->field('a.id')->join('sp_shops b','a.shop_id = b.id','INNER')->where($wheretime)->where('a.state', 1)->order($sorttime)->sum('a.total_price');

        //本月订单金额
        $ordermoney = Db::name('order')->alias('a')->field('a.id')->join('sp_shops b','a.shop_id = b.id','INNER')->where($wheretime)->where("a.addtime >= '".$starttime."' and a.addtime <= '".$endtime."'")->order($sorttime)->sum('a.total_price');

        $tuicount = Db::name('th_apply')->field('id')->where($wheretime0)->where('thfw_id','in','1,2')->where("apply_time >= '".$starttime."' and apply_time <= '".$endtime."'")->order($sorttime1)->count();
        //dump( Db::getLastSql());
        $billing['accountDays'] = $jsday;
        $billing['money'] = $ordermoneytotal * (100-$service_rate) / 100 + $profits['price'];
        $billing['monthDealCount'] = Db::name('order')->alias('a')->field('a.id')->join('sp_shops b','a.shop_id = b.id','INNER')->where($wheretime)->where("a.addtime >= '".$starttime."' and a.addtime <= '".$endtime."'")->order($sorttime)->count();
        $billing['monthDealMoney'] = $ordermoney;
        $billing['monthReturnCount'] = Db::name('th_apply')->field('id')->where($wheretime0)->where('thfw_id','in','1,2')->where("apply_time >= '".$starttime."' and apply_time <= '".$endtime."'")->order($sorttime1)->count();
        $billing['monthReturnMoney'] = Db::name('th_apply')->field('tui_price')->where($wheretime0)->where('thfw_id','in','1,2')->where("apply_time >= '".$starttime."' and apply_time <= '".$endtime."'")->order($sorttime1)->sum('tui_price');

        //->where('start_time','elt',time())->where('end_time','gt',time()-3600*24)

        //待发货
        $where1 = array('a.shop_id'=>$supplierId,'a.state'=>1,'a.fh_status'=>0,'a.order_status'=>0,'a.is_show'=>1);
        $sort1 = array('a.pay_time'=>'desc','a.id'=>'desc');


        $send_num = Db::name('order')->alias('a')->field('a.id,a.ordernumber,a.coupon_id,a.total_price,a.state,a.fh_status,a.order_status,a.shouhou,a.ping,a.is_show,a.ping,a.order_type,a.pin_type,a.pin_id,a.shop_id,a.zdsh_time,a.time_out,b.shop_name')->join('sp_shops b','a.shop_id = b.id','INNER')->where($where1)->order($sort1)->count();
        if($send_num == 0){
            $send_num = "";
        }
        //待收货
        $where2 = array('a.shop_id'=>$supplierId,'a.state'=>1,'a.fh_status'=>1,'a.order_status'=>0,'a.is_show'=>1);
        $sort2 = array('a.fh_time'=>'desc','a.id'=>'desc');
        $shou_num = Db::name('order')->alias('a')->field('a.id,a.ordernumber,a.coupon_id,a.total_price,a.state,a.fh_status,a.order_status,a.shouhou,a.ping,a.is_show,a.ping,a.order_type,a.pin_type,a.pin_id,a.shop_id,a.zdsh_time,a.time_out,b.shop_name')->join('sp_shops b','a.shop_id = b.id','INNER')->where($where2)->order($sort2)->count();
        if($shou_num == 0){
            $shou_num = "";
        }
        //待评价
        $where3 = array('a.shop_id'=>$supplierId,'a.state'=>1,'a.fh_status'=>1,'a.order_status'=>1,'a.ping'=>0,'a.is_show'=>1);
        $sort3 = array('a.coll_time'=>'desc','a.id'=>'desc');
        $ping_num = Db::name('order')->alias('a')->field('a.id,a.ordernumber,a.coupon_id,a.total_price,a.state,a.fh_status,a.order_status,a.shouhou,a.ping,a.is_show,a.ping,a.order_type,a.pin_type,a.pin_id,a.shop_id,a.zdsh_time,a.time_out,b.shop_name')->join('sp_shops b','a.shop_id = b.id','INNER')->where($where3)->order($sort3)->count();
        if($ping_num == 0){
            $ping_num = "";
        }
        //待付款
        $where4 = array('a.shop_id'=>$supplierId,'a.state'=>0,'a.fh_status'=>0,'a.order_status'=>0,'a.is_show'=>1);
        $sort4 = array('a.addtime'=>'desc','a.id'=>'desc');
        $pay_num = Db::name('order')->alias('a')->field('a.id,a.ordernumber,a.coupon_id,a.total_price,a.state,a.fh_status,a.order_status,a.shouhou,a.ping,a.is_show,a.ping,a.order_type,a.pin_type,a.pin_id,a.shop_id,a.zdsh_time,a.time_out,b.shop_name')->join('sp_shops b','a.shop_id = b.id','INNER')->where($where4)->order($sort4)->count();
        if($pay_num == 0){
            $pay_num = "";
        }
        //退换货
        $huan_num=Db::name('th_apply')->field('id')->where(array('shop_id'=>$supplierId))->where('thfw_id','in','1,2,3')->order($sorttime1)->count();
        if($huan_num == 0){
            $huan_num = "";
        }
        $shopinfores = array('supplier'=>$shops,'couponres'=>$couponres,'promotionres'=>$promotionres,'cxgoodres'=>$cxgoodres,'billing'=>$billing,'pay_num'=>$pay_num,'send_num'=>$send_num,'shou_num'=>$shou_num,'ping_num'=>$ping_num,'huan_num'=>$huan_num);


        //$shopinfores = array('supplier'=>$shops,'couponres'=>$couponres,'promotionres'=>$promotionres,'cxgoodres'=>$cxgoodres,'billing'=>$billing);
        datamsg(200,'获取商家信息成功',$shopinfores);
    }

    //修改店铺基本信息
    public function setSupplierInfo()
    {

        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }

        $data = htmlspecialchars_decode(input('post.shop_info'));
        $data = json_decode($data,true);
        $data['id'] = $supplierId;
        $result = $this->validate($data, 'supplier');
        if (true !== $result) {
            datamsg(400, $result);
        }
        $shops = Db::name('supplier')->where('id', $supplierId)->field('id,logo')->find();
        if(!$shops){
            datamsg(400, '找不到相关商店信息');
        }

        $data['latlon'] = str_replace('，', ',', $data['latlon']);
        if (strpos($data['latlon'], ',') == false) {
            datamsg(400, '地址坐标参数错误');
        }

        $latlon = explode(',', $data['latlon']);

        if (empty($data['wxnum'])) {
            $data['wxnum'] = '';
        }

        if (empty($data['qqnum'])) {
            $data['qqnum'] = '';
        }

        if (empty($data['sertime'])) {
            $data['sertime'] = '';
        }

        $data['search_keywords'] = str_replace('，', ',', $data['search_keywords']);
        // 启动事务
        Db::startTrans();
        try{
            $count = Db::name('supplier')->update(array(
                'supplier_name' => $data['supplier_name'],
                'supplier_desc' => $data['supplier_desc'],
                'search_keywords' => $data['search_keywords'],
                'contacts' => $data['contacts'],
                'telephone' => $data['telephone'],
                'wxnum' => $data['wxnum'],
                'qqnum' => $data['qqnum'],
                'logo' => $data['logo'],
                'sertime' => $data['sertime'],
                'pro_id' => $data['pro_id'],
                'city_id' => $data['city_id'],
                'area_id' => $data['area_id'],
                'address' => $data['address'],
                'lng' => $latlon[0],
                'lat' => $latlon[1],
                'fenxiao' => $data['fenxiao'],
                'id' => $data['id']
            ));
             // 提交事务
            Db::commit();
            datamsg(200, '保存信息成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '保存信息失败');
        }
    }

    //获取店铺的订单数和销售额，条件：今日、昨日、总计，默认总计
    public function getSupplierDataProfile(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }

        $filter = input('post.filter');
        if(!$filter || !in_array($filter, array(1,2,10))){
            $filter = 10;
        }
        $where['supplier_id'] = $supplierId;
        $where['state']   = 1;
        $shop = [];
        $shop['orderCount'] = db('order')->where($where)->where('order_status','neq',3)->count();
        $shop['totalSales'] = db('order')->where($where)->where('order_status','neq',3)->sum('goods_price');
        $shop['monthCount'] = db('order')->where($where)->where('order_status','neq',3)->whereTime('addtime','month')->count();
        
        datamsg('200','获取信息成功',$shop);
    }

    //获取商家客服账号信息
    public function getServiceAccount(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
        }

        $serviceAccount = Db::name('member')->where('shop_id', $supplierId)->field('id,user_name,phone,qrcodeurl')->find();
        if($serviceAccount){
            datamsg(200,'获取成功',$serviceAccount);
        }else{
            datamsg(400,'获取失败');
        }
    }
    //修改商家客服账号信息
    public function editServiceAccount(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
        }
        $data = input('post.');
        $smsCodeModel = new SmsCodeModel();
        $checkSmsCode = $smsCodeModel->checkSmsCode($data['sms_code'],$data['new_phone'],5);
        if($checkSmsCode['status'] == 400){
            datamsg(400,$checkSmsCode['mess']);
        }
        $member = Db::name('member')->where('phone', $data['new_phone'])->find();
        if(!$member){
            datamsg(400,'手机号码未注册成会员');
        }
        if(!empty($member['shop_id'])){
            datamsg(400,'该手机号码已绑定商家');
        }
        // 启动事务
        Db::startTrans();
        try {
            Db::name('member')->update(array('id' => $member['id'], 'shop_id' => $supplierId));
            // 提交事务
            Db::commit();
            datamsg(200, '绑定客服账号成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '绑定客服账号失败');
        }
    }
}