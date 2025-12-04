<?php

namespace app\common\controller;

use app\api\model\GoodsOption;
use think\Controller;
use think\Db;
use think\Log;


class Commission extends Controller{

    //佣金计算
    public function calculate(){
        //上月开始时间戳
        $start = strtotime(date('Y-m-01 00:00:00', strtotime('-1 month')));
        //上月结束时间戳
        $end = strtotime(date('Y-m-t 23:59:59', strtotime('-1 month')));
        $time = time();

        $list = Db::name('shop_recommend')->group('pid')->column('pid');

        $data = [];
        foreach ($list as $k=>$v){
            //一级店铺
            $level_one = Db::name('shop_recommend')->where('pid',$v)->column('shop_id');
            $data[$k]['shop_id'] = $v;
            $data[$k]['level_one'] = $level_one;
            $data[$k]['level_two'] = [];
            //二级店铺
            foreach ($level_one as $vv){
                $level_two = Db::name('shop_recommend')->where('pid',$vv)->column('shop_id');
                if (count($level_two) > 0){
                    $data[$k]['level_two'] = array_merge($data[$k]['level_two'],$level_two);
                }
            }
        }
        if (empty($data)){
            datamsg(400,'400');
        }

        //设置的佣金比例
        $config_v1 = Db::name('shop_commission')->where(['type'=>1,'status'=>1])->order('id','desc')->select();
        usort($config_v1, function($a, $b) {
            return $b['complete'] - $a['complete'];
        });
        $config_v2 = Db::name('shop_commission')->where(['type'=>2,'status'=>1])->select();
        usort($config_v2, function($a, $b) {
            return $b['complete'] - $a['complete'];
        });

        // 启动事务
        Db::startTrans();
        try {
            foreach ($data as $v){
                //订单完成率
                $total = Db::name('order')
                    ->where('shop_id',$v['shop_id'])
                    ->where('order_status','<>',3)
                    ->whereBetween('addtime',[$start,$end])
                    ->count();
                $timeout = Db::name('order')
                    ->where(['shop_id'=>$v['shop_id'],'is_fine'=>1])
                    ->where('order_status','<>',3)
                    ->whereBetween('addtime',[$start,$end])
                    ->count();
                if ($total == 0 || $timeout == 0){
                    //当前店铺订单完成率为0,直接跳出当前循环
                    continue;
                }
                $finish = ($timeout / $total) * 100;

                foreach ($config_v1 as $v1){
                    if ($finish > $v1['complete']){
                        $commission_v1 = $v1['commission'] / 100;//1级佣金比列
                        break;
                    }
                }

                foreach ($config_v2 as $v2){
                    if ($finish > $v2['complete']){
                        $commission_v2 = $v2['commission'] / 100;//2级佣金比例
                        break;
                    }
                }

                $total_price = 0;
                //一级分佣
                foreach ($v['level_one'] as $shop_v1){
                    $order_v1 = Db::name('order')->alias('a')
                        ->join('order_goods b','a.id=b.order_id')
                        ->join('goods c','b.goods_id=c.id')
                        ->field('a.id,a.total_price,c.shop_price,c.cost_price,c.shop_id,c.hasoption,b.goods_id,b.goods_attr_id')
                        ->where(['shop_id'=>$shop_v1,'shouhou'=>0])
                        ->whereBetween('finish_time',[$start,$end])
                        ->select();
                    if (count($order_v1) > 0){
                        foreach ($order_v1 as $item_v1){
                            if ($item_v1['hasoption'] == 1) {
                                $goods_options = (new GoodsOption())->getGoodsOption($item_v1['goods_id'], $item_v1['goods_attr_id']);
                                $item_v1['cost_price'] = $goods_options['cost_price'];
                                $item_v1['shop_price'] = $goods_options['shop_price'];
                            }

                            if ($item_v1['shop_id'] > 0){//自营商品
                                $price_v1 = ($item_v1['total_price'] - $item_v1['cost_price']) * $commission_v1;
                            }else{//采购商品
                                $price_v1 = ($item_v1['total_price'] - $item_v1['shop_id']) * $commission_v1;
                            }
                            $total_price += $price_v1;

                            //增加佣金记录明细
                            Db::name('commission_date')->insert([
                                'shop_id'=>$v['shop_id'],
                                'price'=>$price_v1,
                                'order_id'=>$item_v1['id'],
                                'add_time'=>$time,
                            ]);
                        }
                    }
                }

                //二级分佣
                if (count($v['level_two']) > 0){
                    foreach ($v['level_two'] as $shop_v2){
                        $order_v2 = Db::name('order')->alias('a')
                            ->join('order_goods b','a.id=b.order_id')
                            ->join('goods c','b.goods_id=c.id')
                            ->field('a.id,a.total_price,c.shop_price,c.cost_price,c.shop_id,c.hasoption,b.goods_id,b.goods_attr_id')
                            ->where(['shop_id'=>$shop_v2,'shouhou'=>0])
                            ->whereBetween('finish_time',[$start,$end])
                            ->select();
                        if (count($order_v2) > 0){
                            foreach ($order_v2 as $item_v2){
                                if ($item_v2['hasoption'] == 1) {
                                    $goods_options = (new GoodsOption())->getGoodsOption($item_v2['goods_id'], $item_v2['goods_attr_id']);
                                    $item_v2['cost_price'] = $goods_options['cost_price'];
                                    $item_v2['shop_price'] = $goods_options['shop_price'];
                                }

                                if ($item_v2['shop_id'] > 0){//自营商品
                                    $price_v2 = ($item_v2['total_price'] - $item_v2['cost_price']) * $commission_v2;
                                }else{//采购商品
                                    $price_v2 = ($item_v2['total_price'] - $item_v2['shop_id']) * $commission_v2;
                                }
                                $total_price += $price_v2;

                                //增加佣金记录明细
                                Db::name('commission_date')->insert([
                                    'shop_id'=>$v['shop_id'],
                                    'price'=>$price_v2,
                                    'order_id'=>$item_v2['id'],
                                    'add_time'=>$time,
                                ]);
                            }
                        }
                    }
                }

                //增加佣金记录
                if ($total_price > 0){
                    $log_id = Db::name('commission_log')->insertGetId([
                        'shop_id'=>$v['shop_id'],
                        'date'=>date('Y-m'),
                        'total_price'=>$total_price,
                    ]);
                    Db::name('commission_date')
                        ->where(['shop_id'=>$v['shop_id'],'add_time'=>$time])
                        ->update(['cid'=>$log_id]);
                }
            }

            // 提交事务
            Db::commit();
            datamsg(200, '成功');
        } catch (\Exception $e) {
            Log::info($e->getTraceAsString());
            // 回滚事务
            Db::rollback();
            datamsg(400,'失败');
        }
    }
}