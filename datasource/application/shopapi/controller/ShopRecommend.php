<?php

namespace app\shopapi\controller;

use think\Db;

class ShopRecommend extends Common{

    //我的分销
    public function info(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $shop_admin_id = $tokenRes['shop_admin_id'];
        }

        //商家手机号
        $data['phone'] = Db::name('shop_admin')->where('id',$shop_admin_id)->value('phone');

        //商家logo
        $shopInfo = Db::name('shops')->where('id',$shopId)->find();
        $data['logo'] = $shopInfo['logo'];
        $data['recode'] = $shopInfo['recode'];

        //商家推荐人手机号
        $data['p_phone'] = Db::name('shop_recommend')->alias('a')
            ->join('shop_admin b','a.pid=b.shop_id','LEFT')
            ->where('a.shop_id',$shopId)
            ->value('b.phone');

        //分销等级
        $data['level'] = 0;

        //团队总人数
        $data['total'] = 0;

        $list = Db::name('shop_recommend')->where('pid',$shopId)->select();
        if (!empty($list)){
            $data['level'] = 1;
            $data['total'] = count($list);
            $shopArr = array_column($list,'shop_id');
            foreach ($list as $v){
                $child = Db::name('shop_recommend')->where('pid',$v['shop_id'])->select();
                if (!empty($child)){
                    $data['level'] = 2;
                    $data['total'] += count($child);
                    $shopArr[] = $v['shop_id'];
                }
            }
        }

        //佣金明细数
        $data['count'] = Db::name('commission_shop')->where('shop_id',$shopId)->count();

        $data['order']['invalid'] = 0;//无效佣金订单数(未支付，取消，退款)
        $data['order']['wait'] = 0;//待收获订单数（已发货，未确认收货）
        $data['order']['settlement'] = 0;//未结算佣金订单数（已完成，未到结算日）

        if (!empty($shopArr)){
//            $data['order']['invalid'] = Db::name('order')->where(function ($q) use ($shopArr){
//                $q->where(['is_show'=>1,'shouhou'=>0,'state'=>0,])->whereIn('shop_id',$shopArr);
//            })->whereOr(function ($q) use ($shopArr){
//                $q->where(['is_show'=>1,'shouhou'=>0,'order_status'=>3,])->whereIn('shop_id',$shopArr);
//            })->whereOr(function ($q) use ($shopArr){
//                $q->where(['is_show'=>1,'shouhou'=>1])->whereIn('shop_id',$shopArr);
//            })->count();
//
//            $data['order']['wait'] = Db::name('order')
//                ->where(['is_show'=>1,'shouhou'=>0,'state'=>1,'fh_status'=>1,'order_status'=>0])
//                ->whereIn('shop_id',$shopArr)
//                ->count();
//
//            $now_time = time();
//            $data['order']['settlement'] = Db::name('order')
//                ->where(['is_show'=>1,'shouhou'=>0,'order_status'=>1])
//                ->whereIn('shop_id',$shopArr)
//                ->where('finish_time','>',$now_time)
//                ->count();
            //联盟订单重新统计
            $data['order']['invalid'] = Db::name('order')->alias('a')
                ->field('a.*,b.user_name,b.phone,c.shop_name')
                ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
                ->join('sp_shops c', 'a.shop_id = c.id')
                ->join('sp_order_after_sale d', 'a.id = d.order_id', 'LEFT')
                ->whereIn('a.shop_id',$shopArr)
                ->where( "a.state=0 or a.order_status=3 or (a.shouhou=1 and d.status<>3)")->count();

            $data['order']['wait'] = Db::name('order')->alias('a')
                ->field('a.*,b.user_name,b.phone,c.shop_name')
                ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
                ->join('sp_shops c', 'a.shop_id = c.id')
                ->join('sp_order_after_sale d', 'a.id = d.order_id', 'LEFT')
                ->whereIn('a.shop_id',$shopArr)
                ->where( ['a.state' => 1, 'a.is_commission' => 0])
                ->where("(a.shouhou = 0 and a.order_status <> 3) or (a.shouhou=1 and d.status=3)")
                ->count();

            $data['order']['settlement'] = Db::name('order')->alias('a')
                ->field('a.*,b.user_name,b.phone,c.shop_name')
                ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
                ->join('sp_shops c', 'a.shop_id = c.id')
                ->join('sp_order_after_sale d', 'a.id = d.order_id', 'LEFT')
                ->whereIn('a.shop_id',$shopArr)
                ->where( ['a.is_commission' => 1])->count();
        }

        //总分销佣金
        $data['total_price'] = Db::name('shop_wallet')->where('shop_id',$shopId)->value('total_commission');

        datamsg(200,'成功',$data);
    }

    //我的团队
    public function team(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $size = input('param.size') ?  input('param.size') : 10;
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $list = Db::name('shop_recommend')->alias('a')
            ->join('shops b','a.shop_id = b.id')
            ->field('b.logo,b.shop_name,a.add_time,a.shop_id')
            ->where('a.pid',$shopId)
            ->order('a.add_time','asc')
            ->paginate($size)
            ->each(function ($v){
                $v['child_level'] = Db::name('shop_recommend')->alias('a')
                    ->join('shops b','a.shop_id = b.id')
                    ->field('b.logo,b.shop_name,a.add_time')
                    ->where('a.pid',$v['shop_id'])
                    ->order('a.add_time','asc')
                    ->select();
                return $v;
            });

        datamsg(200,'成功',set_lang($list));
    }

    //佣金明细
    public function log(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $size = input('param.size') ?  input('param.size') : 10;
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        if(!input('post.date')){
            datamsg(400,'参数错误');
        }

        $filter = input('post.filter');
        if(!$filter || !in_array($filter, [1,2,3])){
            $filter = 1;
        }
        $where = [];

        $log = Db::name('commission_shop')->where(['shop_id'=>$shopId,'date'=>input('post.date')])->find();

        $list = Db::name('commission_shop_log')->alias('a')
            ->join('order b','a.order_id = b.id','LEFT')
            ->join('shops c','b.shop_id = c.id','LEFT')
            ->field('b.ordernumber,a.price,c.shop_name,b.total_price as order_price,a.addtime')
            ->where('a.cid',$log['id'])
            ->where($where)
            ->paginate($size);

        $data['month_total'] = $log['total_price'] ? $log['total_price'] : 0;//本月累计佣金
        //总累计佣金
        $data['total'] = Db::name('commission_shop')
            ->where('shop_id',$shopId)
            ->sum('total_price');//总累计佣金

        datamsg(200,'成功',set_lang(['count'=>$data,'list'=>$list]));
    }
}