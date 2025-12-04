<?php

namespace app\common\controller;

use think\Controller;
use think\Db;

class Order extends Controller{

    //未支付订单超时自动取消
    public function timeout(){
        $time = time();
        $where = [
            'state'=>['=',0],'shouhou'=>['=',0],'time_out'=>['<',$time],'order_status'=>['<>',3]
        ];
        Db::name('order')->where($where)->update(['order_status'=>3,'can_time'=>$time]);
        datamsg(200, '成功');
    }

    //未确认收货订单超时自动确认收货
    public function confirm(){
        $time = time();
        $where = [
            'state'=>1,'shouhou'=>0,'fh_status'=>1,'order_status'=>0
        ];
        Db::name('order')
            ->where($where)
            ->where('zdsh_time','<',$time)
            ->update(['order_status'=>1,'coll_time'=>$time]);
        datamsg(200, '成功');
    }
}