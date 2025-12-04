<?php
namespace app\api\controller;

use think\Db;

class Data extends Common{
    //总数据统计
    public function index(){
        $token = input('post.token');
        $start_time = strtotime(input('post.start_time'));
        $end_time = strtotime(input('post.end_time'));
        if(!$token || $token == '' || $token != 'Mua6688mAu6699app3355'){
            datamsg(100,'Yêu cầu tham số sai');
        }
        //访问次数
        $visit_count['data'] = Db::name('browse_records')->whereBetween('time',[$start_time,$end_time])->count();
        $visit_count['time'] = date('Y/m/d',$start_time) .'-'. date('Y/m/d',$end_time);

        //新交易者
        $new_traders['data'] = Db::name('order')
            ->where(['state'=>1,'country'=>'Việt Nam'])
            ->whereBetween('addtime',[$start_time,$end_time])
            ->group('user_id')
            ->count();
        $new_traders['time'] = date('Y/m/d',$start_time) .'-'. date('Y/m/d',$end_time);

        //产品数量
        $total_products['data'] = Db::name('goods')
            ->where('is_recycle',0)
            ->whereBetween('addtime',[$start_time,$end_time])
            ->count();
        $total_products['time'] = date('Y/m/d',$start_time) .'-'. date('Y/m/d',$end_time);

        //上市销售的新品
        $new_products['data'] = Db::name('goods_shop')->alias('a')
            ->join('sp_goods b','a.goods_id=b.id')
            ->where('a.status',1)
            ->whereBetween('b.addtime',[$start_time,$end_time])
            ->group('a.goods_id')
            ->count();
        $new_products['time'] = date('Y/m/d',$start_time) .'-'. date('Y/m/d',$end_time);

        //交易数量
        $total_transactions['data'] = Db::name('order')
            ->where(['state'=>1,'country'=>'Việt Nam'])
            ->whereBetween('addtime',[$start_time,$end_time])
            ->count();
        $total_transactions['time'] = date('Y/m/d',$start_time) .'-'. date('Y/m/d',$end_time);

        //成功交易数量
        $successful_transactions['data'] = Db::name('order')
            ->where(['state'=>1,'shouhou'=>0,'country'=>'Việt Nam'])
            ->whereBetween('addtime',[$start_time,$end_time])
            ->count();
        $successful_transactions['time'] = date('Y/m/d',$start_time) .'-'. date('Y/m/d',$end_time);

        //不成功交易数量
        $unsuccessful_transactions['data'] = $total_transactions['data'] - $successful_transactions['data'];
        $unsuccessful_transactions['time'] = date('Y/m/d',$start_time) .'-'. date('Y/m/d',$end_time);

        //成功交易的金额
        $total_transaction_amount['data'] = Db::name('order')
            ->where(['state'=>1,'shouhou'=>0,'country'=>'Việt Nam'])
            ->whereBetween('addtime',[$start_time,$end_time])
            ->sum('total_price');
        $total_transaction_amount['time'] = date('Y/m/d',$start_time) .'-'. date('Y/m/d',$end_time);

        datamsg(200,'Thành công',[
            'visit_count' => $visit_count,
            'new_traders' => $new_traders,
            'total_products' => $total_products,
            'new_products' => $new_products,
            'total_transactions' => $total_transactions,
            'successful_transactions' => $successful_transactions,
            'unsuccessful_transactions' => $unsuccessful_transactions,
            'total_transaction_amount' => $total_transaction_amount,
        ]);
    }
}
