<?php

namespace app\shop\controller;
use app\shop\controller\Common;
use think\Db;

class Index extends Common
{
    public function index(){
        $webconfig = $this->webconfig;
        $shopMember = Db::name('member')->where('shop_id',session('shopsh_id'))->field('id')->find();
        $this->assign('webconfig',$webconfig);
        $this->assign('shopMember',$shopMember);
        $plugins=db('plugin')->where(['status'=>1,'name'=>'through','isclose'=>1])->find();
        if($plugins){
            $this->assign('through',1);
        }

        return $this->fetch();
    }

    public function index_v3(){
        $shopId = session('shopsh_id');

        // $today = date('Y-m-d');//今日日期
        // $today_start = $start = strtotime(date('Y-m-d 00:00:00'));//今日开始时间戳
        // $today_end = strtotime(date('Y-m-d 23:59:59'));//今日结束时间戳
        // $month_start = strtotime(date('Y-m-01 00:00:00'));//本月开始时间戳
        // $month_end = strtotime(date('Y-m-t 23:59:59'));//本月结束时间戳

        // 本月成交金额
        $month_total = Db::name('order')
            // ->where(['shop_id'=>$shopId,'state'=>1,'shouhou'=>0])
            // ->whereBetween('pay_time',[$month_start,$month_end])
            ->where(['shop_id' => $shopId, 'state' => 1])
            ->whereBetween('pay_time',[strtotime(date('Y-m-01 00:00:00')), strtotime(date('Y-m-t 23:59:59'))])
            ->sum('total_price');

        // 曲线图 X 轴 当月天数
        $month_day = array_map(
            fn($day) => str_pad((string)$day, 2, '0', STR_PAD_LEFT),
            range(1, (int)date('t'))
        );

        $order = [];
        // 曲线图 X 轴 本月天 订单量
        foreach ($month_day as $v){
            $order['order'][] = Db::name('order')
                ->where(['shop_id' => $shopId, 'state' => 1])
                ->whereBetween('pay_time', [strtotime(date("Y-m-{$v} 00:00:00")), strtotime(date("Y-m-{$v} 23:59:59"))])
                ->count();
        }

        // 曲线图 X 轴 本月天 访客数量
        foreach ($month_day as $v){
            $order['user'][] = Db::name('browse_records')
                ->where('shop_id', $shopId)
                ->where('date', date("Y-m-{$v}"))
                ->count();
        }

        // 曲线图 X 轴 本月天 订单处理数量
        foreach ($month_day as $v){
            $order['send'][] = Db::name('shop_detail')
                ->where(['shop_id' => $shopId, 'zc_type' => 3])
                ->whereBetween('time', [strtotime(date("Y-m-{$v} 00:00:00")), strtotime(date("Y-m-{$v} 23:59:59"))])
                ->count();
        }

        // 曲线图 X 轴 本月天 超时订单数
        foreach ($month_day as $v){
            $order['timeout'][] = Db::name('order')
                ->where(['shop_id' => $shopId, 'state' => 1, 'fh_status' => 1, 'is_fine' => 1])
                ->whereBetween('fh_time', [strtotime(date("Y-m-{$v} 00:00:00")), strtotime(date("Y-m-{$v} 23:59:59"))])
                ->count();
        }

        // 今日销售额
        $data['today_money'] = Db::name('order')
            ->where(['shop_id' => $shopId, 'state' => 1])
            ->whereBetween('pay_time', [strtotime(date("Y-m-d 00:00:00")), strtotime(date("Y-m-d 23:59:59"))])
            ->sum('total_price');

        // 今日订单数
        $data['today_order'] = Db::name('order')
            ->where(['shop_id' => $shopId, 'state' => 1])
            ->whereBetween('pay_time', [strtotime(date("Y-m-d 00:00:00")), strtotime(date("Y-m-d 23:59:59"))])
            ->count();

        // 今日超时订单数
        $data['today_out'] = Db::name('shop_detail')
            ->where(['shop_id' => $shopId, 'zc_type' => 3])
            ->whereBetween('time', [strtotime(date("Y-m-d 00:00:00")), strtotime(date("Y-m-d 23:59:59"))])
            ->count();
//        $data['today_out'] = Db::name('order')
//            ->where(['shop_id' => $shopId, 'state' => 1, 'fh_status' => 1, 'is_fine' => 1])
//            ->whereBetween('fh_time', [strtotime(date("Y-m-d 00:00:00")), strtotime(date("Y-m-d 23:59:59"))])
//            ->count();

        // 今日访客数
        $data['today_browse'] = Db::name('browse_records')
            ->where('shop_id', $shopId)
            ->where('date', date("Y-m-d"))
            ->count();

        // 待处理订单数
        $data['wait_order'] = Db::name('order')
            ->where(['shop_id' => $shopId, 'state' => 1, 'fh_status' => 0])
            ->where('send_out', '>', time())
            ->count();

        // 待售后数量
        // $data['th_order'] = Db::name('th_apply')
        //     ->where(['shop_id' => $shopId, 'apply_status' => 0])
        //     ->count();
        $data['after_sale'] = Db::name('order_after_sale')
            ->where(['shop_id' => $shopId, 'status' => 1])
            ->count();

        //公告
        $notice = Db::name('notification')
            ->field('id,title')
            ->fieldRaw("DATE_FORMAT(FROM_UNIXTIME(create_time),'%Y-%m-%d %H:%i:%s') as time")
            ->whereIn('shop_id',[0,$shopId])
            ->order('create_time','desc')
            ->select();

        //店小二
        $waiter_id = Db::name('shops')->where('id',$shopId)->value('waiter_id');
        $shop_waiter = Db::name('shop_waiter')->where('id',$waiter_id)->find();
        if (empty($shop_waiter)){
            $shop_waiter = ['phone'=>'','email'=>'','img'=>'/static/images/head.png','name'=>''];
        }

        $this->assign('month_day', json_encode($month_day));
        $this->assign('order', json_encode($order));
        $this->assign('data', $data);
        $this->assign('month_total', $month_total);
        $this->assign('shop_waiter', $shop_waiter);
        $this->assign('notice', json_encode($notice));
        return $this->fetch();
    }

    public function record(){
        return json(['status'=>1,'data'=>123]);
    }


    /**
     * 当前等级说明
     */
    public function index_shoplevel(){
        $shop_id = session('shopsh_id');
        $list = Db::name("plugin_shoplevel")->select();
        foreach ($list as $key=>$value){
            $user_shoplevel_id = Db::name("plugin_shoplevel_user")->where(["shop_id"=>$shop_id,"status"=>1])->order("shoplevel_id","DESC")->value("shoplevel_id");
            if($value['id'] == $user_shoplevel_id){
                $list[$key]['status'] = 1;
            }else{
                $list[$key]['status'] = 0;
            }

        }
        $this->assign("list",$list);
        return $this->fetch("index_shoplevel");
    }


    /**
     * 用户充值等级信息
     */
    public function index_shoplevel_submit(){
        $shop_id = session('shopsh_id');
        if(Request()->isAjax()){
            $params = input();
            if(!isset($params['shoplevel_id']) || empty($params['shoplevel_id'])){
                return json(['status'=>false,'msg'=>'请选择充值等级']);
            }
            if(!isset($params['voucher_img']) || empty($params['voucher_img'])){
                return json(['status'=>false,'msg'=>'请上传支付凭证']);
            }
            $shoplevel = Db::name("plugin_shoplevel")->where("id",$params['shoplevel_id'])->find();
            if(empty($shoplevel)){
                return json(['status'=>false,'msg'=>'没有找到等级信息']);
            }
            $is_shoplevel_user = Db::name("plugin_shoplevel_user")->where(["shop_id"=>$shop_id,"admin_check"=>1])->count();
            if($is_shoplevel_user){
                return json(['status'=>false,'msg'=>"您已经申请等级了，等待后台管理员审核"]);
            }
            $member_user_id = Db::name("member")->where("shop_id",$shop_id)->value("id");
            $user_id = $member_user_id ? $member_user_id : 0;

            $user_shoplevel_has = Db::name("plugin_shoplevel_user")->where(["shop_id"=>$shop_id,"shoplevel_id"=>$params['shoplevel_id']])->find();
            if($user_shoplevel_has['status'] == 1){
                return json(['status'=>false,'msg'=>"您已经升级过当前等级"]);
            }
            if($user_shoplevel_has){
                $user_shoplevel_has['user_id'] = $user_id;
                $user_shoplevel_has['shop_id'] = $shop_id;
                $user_shoplevel_has['level_name'] = $shoplevel['level_name'];
                $user_shoplevel_has['status'] = 0;
                $user_shoplevel_has['updated_at'] = time();
                $user_shoplevel_has['voucher_img'] = $params['voucher_img'];
                $user_shoplevel_has['bond'] = $shoplevel['bond'];
                $user_shoplevel_has['rate'] = $shoplevel['rate'];
                $user_shoplevel_has['admin_check'] = 1;
                $result = Db::name("plugin_shoplevel_user")->update($user_shoplevel_has);
            }else{
                $data['shoplevel_id'] = $params['shoplevel_id'];
                $data['user_id'] = $user_id;
                $data['shop_id'] = $shop_id;
                $data['level_name'] = $shoplevel['level_name'];
                $data['status'] = 0;
                $data['created_at'] = time();
                $data['updated_at'] = time();
                $data['voucher_img'] = $params['voucher_img'];
                $data['bond'] = $shoplevel['bond'];
                $data['rate'] = $shoplevel['rate'];
                $data['admin_check'] = 1;
                $result = Db::name("plugin_shoplevel_user")->insertGetId($data);
            }
            if($result){
                return json(['status'=>true,'msg'=>'申请成功']);
            }else{
                return json(['status'=>false,'msg'=>'申请失败']);
            }

        }else{
            $config = Db::name("plugin_shoplevel_config")->select();
            $list = Db::name("plugin_shoplevel")->select();
            $shoukuan = Db::name("plugin_shoplevel_config")->where("enname","pay_code_img")->value("value");
            $this->assign("shoukuan",$shoukuan);
            $this->assign("config",$config);
            $this->assign("list",$list);
            return $this->fetch("index_shoplevel_submit");
        }
    }


    /**
     * 根据等级信息获取等级
     */
    public function shop_level_name(){
        $params = input();
        $shoplevel = Db::name("plugin_shoplevel")->where("id",$params['id'])->find();
        return json(['status'=>true,'data'=>$shoplevel]);
    }

    public function getLatestLanguage()
    {
        $lang = input('lang');
        $version = input('version');
        $lang_id = Db::name('lang')
            ->where('lang_code', $lang)
            ->value('id');
        $langData = Db::name('lang_key')->alias('key')
            ->join('lang_value value', 'key.id = value.lang_key_id')
            ->whereIn('key.client', ['backend', 'all'])
            ->where('value.lang_id', $lang_id)
            ->field('key.key_name,value.value_name')
            ->select();

        $langData = array_column($langData, 'value_name', 'key_name');
        api_return($langData);
    }
}
