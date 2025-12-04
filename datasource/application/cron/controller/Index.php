<?php

namespace app\cron\controller;

use app\api\model\GoodsOption;
use app\Service\AfterSaleService;
use app\Service\FlashSaleService;
use app\Service\GoodsService;
use app\Service\Notification\NotificationService;
use think\Db;
use think\Exception;
use think\exception\DbException;
use think\Log;
use think\Queue;
use app\Service\CommentService;

class Index
{

    /**
     * 定时执行入口
     */
    public function index()
    {
        try {
            // 订单超时发货
            $this->auto_unshipped_order();
        } catch (Exception $e) {
            Log::notice($e);
        }

        try {
            // 未支付订单超时
            $this->auto_cancel_order();
        } catch (Exception $e) {
            Log::notice($e);
        }

        try {
            // 订单结算
            $this->auto_finished_order();
        } catch (Exception $e) {
            Log::notice($e);
        }

        try {
            // 自动收货
            $this->auto_received_order();
        } catch (Exception $e) {
            Log::notice($e);
        }

        try {
            //订单超时提醒
            $this->orderTimeoutNotify();
        } catch (Exception $e) {
            Log::notice($e);
        }
    }

    // 取消超时未支付的订单
    public function auto_cancel_order(){
        $list = Db::name('order')
            ->lock(true)
            ->where('time_out','<=',time())
            ->where('state',0)
            ->where('order_status',0)
            ->limit(100)
            ->select();
        $count = 0;
        foreach ($list as $item){
            Db::name('order')->update(array('order_status'=>3,'can_time'=>time(),'id'=>$item['id']));
            Db::name('order_zong')->update(array('state'=>2,'id'=>$item['zong_id']));
            Db::name('order_goods')->update(array('th_status'=>9,'id'=>$item['id']));
            $orgoodres = Db::name('order_goods')
                ->where('order_id',$item['id'])
                ->field('id,goods_id,order_id,goods_attr_id,goods_num,shop_id')
                ->find();
            //退回库存
            $option_id = 0;
            if ($orgoodres['goods_attr_id'] != ''){
                $goods_option = (new GoodsOption())->getGoodsOption($orgoodres['goods_id'], $orgoodres['goods_attr_id']);
                $option_id = $goods_option['id'];
            }
            GoodsService::incStockForOrder($item['shop_id'], $orgoodres['goods_id'], $orgoodres['goods_num'], $option_id);
            //秒杀库存释放
            FlashSaleService::orderCancel($item['zong_id']);
            $count++;
            print "order_id:".$item['id']."--$count\n";
        }
    }

    public function auto_received_order(){
        $list = Db::name('order')
            ->where('zdsh_time', '<=', time()) // 自动收货时间
            ->where('zdsh_time', '>', 0) // 自动收货时间
           //  ->where('time_out','<=',time())
            ->where('state',1) // 已支付
            ->where('fh_status',1) // 发货状态：已发货
            ->where('order_status',0) // 订单状态：未确认收货
            ->where('shouhou', 0) // 售后状态：无售后
            ->select();
        $count = 0;
        // 订单售后时间
        $order_finish_time = Db::name('order_timeout')->where(['id'=>'1'])->value('order_finish_time');
        foreach ($list as $item){
            Db::name('order')->where(['id'=>$item['id']])->update(['order_status'=>1,'coll_time'=>time(),'finish_time'=>time()+$order_finish_time*24*3600]);

            //订单完成app推送
            NotificationService::sendAppNotificationByUserId([
                'user_id' => $item['user_id'],
                'title' => 'Đơn hàng đã hoàn thành',
                'body' => 'Đơn hàng của bạn đã hoàn thành! Cảm ơn bạn đã ủng hộ, rất mong được phục vụ bạn lần sau!'
            ]);
        }
    }

    // 订单超时发货
    // 1、采购订单，商家扣除处罚金，订单被进货平台接管
    // 2、自营订单，商家扣除处罚金，订单退款给会员
    public function auto_unshipped_order_old(){
        $shop_id = 101;//官方店铺
        $list = Db::name('order')
            ->where('state',1)
            ->where('fh_status',0)
            ->where('send_out','<',time())
            ->where('is_send_out',0)
            ->select();
        $count = 0;
        $send_out_num_max = 3;
        foreach ($list as $item){
            $shop_data = Db::name('shops')->where(['id'=>$item['shop_id']])->find();
//            if($item['supplier_id']==0){
//                // todo 采购订单超时发货
//                // 更新订单状态
//                Db::name('order')->where(['id'=>$item['id']])->update([
//                    'is_send_out'=>1,
//                    'fh_status'=>1,
//                    'fh_time'=>time(),
//                    'shop_id' => $shop_id,
//                ]);
//                $order_purchase = Db::name('order_purchase')->where(['order_id'=>$item['id']])->find();
//                if(empty($order_purchase)){
//                    $orderNumber = 'DP' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
//                    // 订单商品
//                    $orgoodres = Db::name('order_goods')
//                        ->where('order_id',$item['id'])
//                        ->field('id,goods_id,order_id,goods_attr_id,goods_num,shop_id')
//                        ->find();
//                    // 商品信息
//                    $goods_info = Db::name('goods')->where(['id'=>$orgoodres['goods_id']])->find();
//                    Db::name('order_purchase')->insert([
//                        'order_number'=>$orderNumber,
//                        'shop_id'=>$item['shop_id'],
//                        'order_id'=>$item['id'],
//                        'total_price'=>0,
//                        'state'=>1,
//                        'addtime'=>time(),
//                    ]);
//                }else{
//                    Db::name('order_purchase')->where(['order_id'=>$item['id']])->update([
//                        'total_price'=>0,
//                        'state'=>1,
//                        'addtime'=>time(),
//                    ]);
//                }
//                //TODO 处理商家处罚金，钱包及明细
//                // 商家钱包
//                $shop_wallet = Db::name('shop_wallet')->where(['shop_id'=>$item['shop_id']])->find();
//                // 处罚金比例
//                $shop_fine_rate = Db::name('config')->where(['ename'=>'shop_fine_rate'])->value('value');
//                // 最小处罚金
//                $shop_fine_min = Db::name('config')->where(['ename'=>'shop_fine_min'])->value('value');
//                // 最大处罚金
//                $shop_fine_max = Db::name('config')->where(['ename'=>'shop_fine_max'])->value('value');
//                // 计算处罚金
//                $shop_fine = $item['total_price']*$shop_fine_rate;
//                if($shop_fine<$shop_fine_min){
//                    $shop_fine = $shop_fine_min;
//                }
//                if($shop_fine>$shop_fine_max){
//                    $shop_fine = $shop_fine_max;
//                }
//                if($shop_fine<=$shop_wallet['commission']){
//                    $shop_commission = $shop_fine;
//                    $shop_balance = 0;
//                }else{
//                    $shop_commission = $shop_wallet['commission'];
//                    $shop_balance = $shop_fine-$shop_wallet['commission'];
//                }
//                // 当超时发货次数小于3次时，不扣除处罚金
//                if($shop_data['send_out_num']<$send_out_num_max){
//                    $shop_fine = 0;
//                    $shop_commission = 0;
//                    $shop_balance = 0;
//                }
//                $remark = $shop_fine;
//                // 写入商家财务账单明细
//                Db::name('shop_detail')->insert([
//                    'time' => time(),
//                    'de_type' => 2,
//                    'zc_type' => 3,
//                    'price' => $shop_fine,
//                    'balance' => $shop_balance,
//                    'commission' => $shop_commission,
//                    'table' => 'order',
//                    'table_id' => $item['id'],
//                    'shop_id' => $item['shop_id'],
//                    'wat_id' => $shop_wallet['id'],
//                    'before_price' => $shop_wallet['total_balance'],
//                    'now_price' => $shop_wallet['total_balance']-$shop_fine,
//                    'remark' => $remark,
//                ]);
//                // 更新商家余额
//                if($shop_fine>0){
//                    Db::name('shop_wallet')->where(['id'=>$shop_wallet['id']])->update(['total_balance'=>$shop_wallet['total_balance']-$shop_fine]);
//                    if($shop_balance>0){
//                        Db::name('shop_wallet')->where(['id'=>$shop_wallet['id']])->update(['balance'=>$shop_wallet['balance']-$shop_balance]);
//                    }
//                    if($shop_commission>0){
//                        Db::name('shop_wallet')->where(['id'=>$shop_wallet['id']])->update(['commission'=>$shop_wallet['commission']-$shop_commission]);
//                    }
//                }
//            }else{
                // todo 自营订单发货
                // 更新订单状态
                Db::name('order')->where(['id'=>$item['id']])->update(['is_send_out'=>1,'shouhou'=>1]);
                // 写入售后退款订单
                $th_number = 'T'.date('YmdHis').substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
                $order_goods = Db::name('order_goods')
                    ->where(['order_id'=>$item['id']])
                    ->find();
                Db::name('th_apply')->insert([
                    'th_number'=>$th_number,
                    'order_id'=>$item['id'],
                    'user_id'=>$item['user_id'],
                    'shop_id'=>$item['shop_id'],
                    'orgoods_id'=>$order_goods['id'],
                    'sh_type'=>0,
                    'th_reason'=>'超时发货退款',
                    'th_content'=>'超时发货退款',
                    'tui_num'=>$order_goods['goods_num'],
                    'refund_price'=>$item['total_price'],
                    'status'=>1,
                    'apply_time'=>time(),
                    'supplier_id'=>$item['supplier_id'],
                    'apply_status'=>4,
                    'agree_time'=>time(),
                    'com_time'=>time(),
                    'dakuan_status'=>4,
                    'dakuan_time'=>time(),
                ]);
                Db::name('order_goods')->where('id',$order_goods['id'])->update([
                    'th_status'=>6,
                    'status'=>1,
                ]);
                // 当买家使用余额支付或者在线支付时，退款到买家账户余额
                if(in_array($item['zf_type'],[1,2])){
                    $memberInfo = Db::name('member')->where(['id'=>$item['user_id']])->find();
                    Db::name('balance_record')->insert([
                        'create_time' => time(),
                        'uid' => $memberInfo['id'],
                        'amount' => $item['total_price'],
                        'old_balance' => $memberInfo['balance'],
                        'new_balance' => $memberInfo['balance']+$item['total_price'],
                        'status' => 1,
                        'type' => 7,
                        'table' => 'order',
                        'table_id' => $item['id'],
                    ]);
                    Db::name('member')->where(['id'=>$item['user_id']])->update(['balance'=>$memberInfo['balance']+$item['total_price']]);
                }
                //TODO 处理商家处罚金，钱包及明细
                // 商家钱包
                $shop_wallet = Db::name('shop_wallet')->where(['shop_id'=>$item['shop_id']])->find();
                // 处罚金比例
                $shop_fine_rate = Db::name('config')->where(['ename'=>'shop_fine_rate'])->value('value');
                // 最小处罚金
                $shop_fine_min = Db::name('config')->where(['ename'=>'shop_fine_min'])->value('value');
                // 最大处罚金
                $shop_fine_max = Db::name('config')->where(['ename'=>'shop_fine_max'])->value('value');
                // 计算处罚金
                $shop_fine = $item['total_price']*$shop_fine_rate;
                if($shop_fine<$shop_fine_min){
                    $shop_fine = $shop_fine_min;
                }
                if($shop_fine>$shop_fine_max){
                    $shop_fine = $shop_fine_max;
                }
                if($shop_fine<=$shop_wallet['commission']){
                    $shop_commission = $shop_fine;
                    $shop_balance = 0;
                }else{
                    $shop_commission = $shop_wallet['commission'];
                    $shop_balance = $shop_fine-$shop_wallet['commission'];
                }
                $remark = $shop_fine;
                //当超时发货次数小于3次时，不扣除处罚金
                if($shop_data['send_out_num']<$send_out_num_max){
                    $shop_fine = 0;
                    $shop_commission = 0;
                    $shop_balance = 0;
                }
                // 写入商家财务账单明细
                Db::name('shop_detail')->insert([
                    'time' => time(),
                    'de_type' => 2,
                    'zc_type' => 3,
                    'price' => $shop_fine,
                    'balance' => $shop_balance,
                    'commission' => $shop_commission,
                    'table' => 'order',
                    'table_id' => $item['id'],
                    'shop_id' => $item['shop_id'],
                    'wat_id' => $shop_wallet['id'],
                    'before_price' => $shop_wallet['total_balance'],
                    'now_price' => $shop_wallet['total_balance']-$shop_fine,
                    'remark' => $remark,
                ]);
                // 更新商家余额
                if($shop_fine>0){
                    Db::name('shop_wallet')->where(['id'=>$shop_wallet['id']])->update(['total_balance'=>$shop_wallet['total_balance']-$shop_fine]);
                    if($shop_balance>0){
                        Db::name('shop_wallet')->where(['id'=>$shop_wallet['id']])->update(['balance'=>$shop_wallet['balance']-$shop_balance]);
                    }
                    if($shop_commission>0){
                        Db::name('shop_wallet')->where(['id'=>$shop_wallet['id']])->update(['commission'=>$shop_wallet['commission']-$shop_commission]);
                    }
                }
//            }
            Db::name('shops')->where(['id'=>$item['shop_id']])->setInc('send_out_num',1);
            $count++;
            $send_out = date('Y-m-d H:i:s',$item['send_out']);
            print "order_id:{$item['id']}--{$send_out}--{$count}\n";
        }
    }

    // 订单结算
    public function auto_finished_order(){
        // 订单售后时间
        $order_finish_time = Db::name('order_timeout')->where(['id'=>'1'])->value('order_finish_time');
        $shop_service_rate = Db::name('config')->where(['ename'=>'shop_service_rate'])->value('value');
        $list = Db::name('order')
            ->where('state',1)
            ->where('fh_status',1)
            ->where('order_status',1)
//            ->where('shouhou',0)
            ->where('is_send_out',0)
            ->where('is_settle',0)
            ->where('finish_time','<=',time())
            ->select();
        $count = 0;
        foreach ($list as $item){
            //更新订单结算状态
            Db::name('order')->where(['id'=>$item['id']])->update([
                'is_settle' => 1
            ]);
            // todo 结算分销员佣金
            $invite_user_amount = 0;
            $shop_amount = $item['settle_amount'];//结算金额
            $order_amount = $item['total_price'];

            if ($shop_amount <= 0){
                continue;
            }

            // 是否结算分享佣金，有售后就不结算
            if($item['shouhou'] == 0 && $item['invite_code'] && $item['invite_profit_amount']>0){
                $invite_member = Db::name('member')->where(['recode'=>$item['invite_code']])->find();
                $invite_user_amount = $item['invite_profit_amount'];
                //增加用户余额
                Db::name('member')->where('id',$invite_member['id'])->setInc('balance',$invite_user_amount);
                //添加用户余额变更记录
                Db::name('balance_record')->insert([
                    'create_time'=>time(),
                    'uid'=>$invite_member['id'],
                    'amount'=>$invite_user_amount,
                    'old_balance'=>$invite_member['balance'],
                    'new_balance'=>$invite_member['balance'] + floatval($invite_user_amount),
                    'status'=>1,
                    'type'=>1,
                    'table'=>'order',
                    'table_id'=>$item['id'],
                ]);
                //更新订单分佣状态
                Db::name('order')->where(['id'=>$item['id']])->update([
                    'is_distribute' => 1
                ]);
            }
            //写入订单结算信息
            if ($item['shouhou'] == 1){
                $after_sale = Db::name('order_after_sale')->where(['order_id'=> $item['id']])->find();
                $order_amount -= $after_sale['refund_amount'];
            }
            $orderNumber = 'DS' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);

            //平台服务费
            // $service_fee = bcmul((1-$shop_service_rate/100),$order_amount,2);
            $service_fee = bcmul((1-$shop_service_rate/100),$order_amount);

            $order_settle_id = Db::name('order_settle')->insertGetId([
                'order_id' => $item['id'],
                'order_number' => $orderNumber,
                'shop_id' => $item['shop_id'],
                'total_price' => $order_amount,
                'rate' => $shop_service_rate/100,
                'amount' => $shop_amount,
                'fee' => $service_fee,
                'invite_profit_amount' => $invite_user_amount,
                'addtime' => time(),
            ]);

            // todo 更新商家财务数据
            // 商家钱包
            $shop_wallet = Db::name('shop_wallet')->where(['shop_id'=>$item['shop_id']])->find();
            // 写入商家财务账单明细
            Db::name('shop_detail')->insert([
                'time' => time(),
                'de_type' => 1,
                'sr_type' => 1,
                'price' => $shop_amount,
                'balance' => $shop_amount,
                'commission' => 0,
                'table' => 'order_settle',
                'table_id' => $order_settle_id,
                'shop_id' => $item['shop_id'],
                'wat_id' => $shop_wallet['id'],
                'before_price' => $shop_wallet['total_balance'],
                'now_price' => $shop_wallet['total_balance']+floatval($shop_amount),
            ]);
            // 更新商家余额
            Db::name('shop_wallet')->where(['id'=>$shop_wallet['id']])->update([
                'total_balance'=>$shop_wallet['total_balance']+floatval($shop_amount),
                'balance'=>$shop_wallet['balance']+floatval($shop_amount)
            ]);
            $count++;
            print "order_id:{$item['id']}--{$count}\n";
        }
    }

    public function auto_commission_shop(){
        // 获取上个月的第一天
//        $firstDayOfLastMonth = strtotime(date('Y-m-01 00:00:00', strtotime('last month')));
        $firstDayOfLastMonth = strtotime(date('Y-m-01 00:00:00'));
        // 获取上个月最后一天
//        $lastDayOfLastMonth = strtotime(date('Y-m-t 23:59:59', strtotime('last month')));
        $lastDayOfLastMonth = strtotime(date('Y-m-t 23:59:59'));
        // 订单售后时间
        $order_finish_time = Db::name('order_timeout')->where(['id'=>'1'])->value('order_finish_time');
        $shop_recommend = Db::name('shop_recommend')->select();
        $shops = [];
        foreach ($shop_recommend as $item){
            $shops[$item['pid']][] = $item['shop_id'];
        }
        $count = 0;
        foreach ($shops as $shop_id => $children){
            $list = Db::name('order')
                ->where('state',1)
                ->where('fh_status',1)
                ->where('order_status',1)
//                ->where('shouhou',0)
                ->where('is_send_out',0)
                ->where('is_commission',0)
                ->where('shop_id','in',$children)
                ->whereBetween('addtime',[$firstDayOfLastMonth,$lastDayOfLastMonth])
                ->where('finish_time','<=',time())
                ->select();
            $order_deal_rate = $this->getMonthOrderDealRate($firstDayOfLastMonth,$lastDayOfLastMonth,$shop_id);
//            $list_num = count($list);
            if($order_deal_rate==0){
                $profit_rate = 0;
            }else{
                $profit_rate = Db::name('shop_commission')->where('status','=',1)->where('order_deal_rate','<',$order_deal_rate)->order('profit_rate desc')->value('profit_rate');
                if(!$profit_rate) $profit_rate = 0;
            }
//            print "{$shop_id}--$list_num--$order_deal_rate--$profit_rate\n";
//            continue;
            $from_commission_shop_ids = [];
            foreach ($children as $from_shop_id){
                $commission_shop_id = Db::name('commission_shop')->insertGetId([
                    'shop_id' => $shop_id,
                    'from_shop_id' => $from_shop_id,
                    'order_deal_rate' => $order_deal_rate,
                    'profit_rate' => $profit_rate,
                    'date' => date('Ym', $firstDayOfLastMonth),
                    'addtime' => time(),
                ]);
                $from_commission_shop_ids[$from_shop_id] = $commission_shop_id;
            }
            if($order_deal_rate>0&&$profit_rate>0){
                $total_price = $total_order_amount = 0;
                foreach ($list as $order_item){
                    if ($order_item['shouhou'] == 1){
                        $after_sale = Db::name('order_after_sale')->where(['order_id'=> $order_item['id']])->find();
                        if (!in_array($after_sale['status'], [AfterSaleService::STATUS_CLOSED])){
                            continue;
                        }
                    }



                    Db::name('commission_shop_log')->insert([
                        'shop_id' => $shop_id,
                        'cid' => $from_commission_shop_ids[$order_item['shop_id']],
                        'from_shop_id' => $order_item['shop_id'],
                        'price' => $order_item['total_price']*$profit_rate,
                        'profit_rate' => $profit_rate,
                        'order_id' => $order_item['id'],
                        'order_amount' => $order_item['total_price'],
                        'date' => date('Ym', $firstDayOfLastMonth),
                        'addtime' => time(),
                    ]);
                    $total_price += $order_item['total_price']*$profit_rate;
                    $total_order_amount += $order_item['total_price'];

                    //更新店铺佣金记录
                    Db::name('commission_shop')->where(['id'=>$from_commission_shop_ids[$order_item['shop_id']]])->update(['total_order_amount'=>$total_order_amount,'total_price'=>$total_price]);

                    //更新订单分佣状态
                    Db::name('order')->where('id',$order_item['id'])->update(['is_commission'=>1]);

                    $count++;
                    print "shop_id:{$shop_id}--order_id:{$order_item['id']}--{$count}\n";
                }
            }

            // 更新上级店铺的财务记录和佣金余额
            $commission_list = Db::name('commission_shop')->where(['shop_id'=>$shop_id,'date'=>date('Ym', $firstDayOfLastMonth)])->select();
            foreach ($commission_list as $commission_item){
                if($commission_item['total_price']>0){
                    $shop_wallet = Db::name('shop_wallet')->where(['shop_id'=>$shop_id])->find();
                    Db::name('shop_detail')->insert([
                        'time' => time(),
                        'de_type' => 1,
                        'sr_type' => 2,
                        'price' => $commission_item['total_price'],
                        'table' => 'commission_shop',
                        'table_id' => $commission_item['id'],
                        'shop_id' => $shop_id,
                        'wat_id' => $shop_wallet['id'],
                        'before_price' => $shop_wallet['total_balance'],
                        'now_price' => $shop_wallet['total_balance']+$commission_item['total_price'],
                        'balance' => 0,
                        'commission' => $shop_wallet['commission']+$commission_item['total_price'],
                    ]);
                    Db::name('shop_wallet')->where(['shop_id'=>$shop_id])->update(['total_balance'=>$shop_wallet['total_balance']+$commission_item['total_price'],'commission'=>$shop_wallet['commission']+$commission_item['total_price'],'total_commission'=>$shop_wallet['total_commission']+$commission_item['total_price']]);
                }
            }
        }
    }

    private function getMonthOrderDealRate($start_time,$end_time,$shop_id){
        $orders = Db::name('order')->field('fh_status,fh_time,send_out,is_fine')
            ->where(['shop_id'=>$shop_id,'state'=>1])
            ->whereBetween('addtime',[$start_time,$end_time])
            ->select();
        $num = 0;
        foreach ($orders as $vv){
            if ($vv['fh_status'] == 0 && $vv['send_out'] < time()){
                $num++;
            }
            if ($vv['fh_status'] == 1 && $vv['is_send_out'] == 1){
                $num++;
            }
        }
        $order_num = count($orders);
//        print "$num--$order_num\n";
        return count($orders)>0?sprintf('%.4f',((count($orders)-$num)/(count($orders)))):0;
    }

    /**
     * 获取文件锁
     * @param $file
     * @return bool true:正在执行，直接路过，false:进行操作
     */
    public function getLock($file)
    {
        $file = ROOT_PATH . 'cron/data/' . $file . '.txt';
        $flag = 0;
        $times = 0;
        $return = false;
        if (file_exists($file)) {
            [$flag, $times] = explode('|', file_get_contents($file));
            $flag = intval($flag);
            $times = intval($times);
            $times++;
            $return = false;
        }

        file_put_contents($file, $flag . '|' . $times);
        return $return;
    }

    public function getUnlock($file)
    {
        $file = ROOT_PATH . 'cron/data/' . $file . '.txt';
        file_put_contents($file, '0|0');
    }

    /**
     * 日志方法
     * @param $file
     * @param $e
     */
    private function log($file, $e)
    {
        file_put_contents(ROOT_PATH . 'cron/log/' . $file . '_' . date('Ymd') . '.log', date('Y-m-d H:i:s') . "\n" . print_r($e, true) . "\n", FILE_APPEND);
    }

    public function pushNotices(){
        $pushModel = new \app\common\controller\Push();
        $message_data['title'] = 'Order Notice';
        $message_data['msg'] = 'You have a new order';
        $message_data['click_type'] = 'payload';
        $message_data['path'] = '/pagesC/order/allOrder';
        $res = $pushModel->send_message('68549e2139a6ac2794001572de45c521',$message_data);
        dump($res);
    }

    public function gtStream(){

        $pushModel = new \app\api\controller\Coldlivepush();
        $res = $pushModel->GetRecordingConfiguration('arn:aws:ivs:ap-northeast-1:637367039621:channel/wDiLbpTtX78F');
        dump($res);
    }

    public function auto_unshipped_order(){
        $list = Db::name('order')
            ->where('state',1)
            ->where('fh_status',0)
            ->where('send_out','<',time())
            ->where('is_send_out',0)
            ->where('shouhou', 0)
            ->select();
        $count = 0;
        $send_out_num_max = 3;
        $afterSaleService = new AfterSaleService();
        foreach ($list as $item){
            // 更新订单状态
            Db::name('order')->where(['id'=>$item['id']])->update(['is_send_out'=>1,'shouhou'=>1]);

            $afterSale = Db::name('order_after_sale')->where(['order_id'=>$item['id']])->find();
            if ($afterSale != null){
                continue;
            }
            

            $shop_data = Db::name('shops')->where(['id'=>$item['shop_id']])->find();
            
            // 写入售后退款订单
            $order_goods = Db::name('order_goods')
                ->where(['order_id'=>$item['id']])
                ->find();
            $afterSale = $afterSaleService->applyAfterSale([
                'reason'         => 'The order has not been shipped due to timeout',
                'desc'           => '',
                'type'           => AfterSaleService::TYPE_REFUND_ONLY,
                'images'         => [],
                'goods_quantity' => $order_goods['goods_num'],
                'is_refund_fee'  => 1,
            ], $item);

            //执行退款，售后完成操作
            $status = AfterSaleService::STATUS_COMPLETED;
            $afterSaleService->refundToUserBalance($item, $item['user_id'], $afterSale['refund_amount'], $afterSale['id']);
            //更新状态
            $afterSaleService->updateAfterSaleAndOrderStatus($afterSale, $status);
            //添加操作记录
            $afterSaleService->addAfterSaleLog($afterSale, 'system', $afterSale['shop_id'], $status);

            //TODO 处理商家处罚金，钱包及明细
            // 商家钱包
            $shop_wallet = Db::name('shop_wallet')->where(['shop_id'=>$item['shop_id']])->find();
            // 处罚金比例
            $shop_fine_rate = Db::name('config')->where(['ename'=>'shop_fine_rate'])->value('value');
            // 最小处罚金
            $shop_fine_min = Db::name('config')->where(['ename'=>'shop_fine_min'])->value('value');
            // 最大处罚金
            $shop_fine_max = Db::name('config')->where(['ename'=>'shop_fine_max'])->value('value');
            // 计算处罚金
            $shop_fine = ceil($item['total_price']*$shop_fine_rate);
            if($shop_fine<$shop_fine_min){
                $shop_fine = $shop_fine_min;
            }
            if($shop_fine>$shop_fine_max){
                $shop_fine = $shop_fine_max;
            }
            if($shop_fine<=$shop_wallet['commission']){
                $shop_commission = $shop_fine;
                $shop_balance = 0;
            }else{
                $shop_commission = $shop_wallet['commission'];
                $shop_balance = $shop_fine-$shop_wallet['commission'];
            }
            $remark = $shop_fine;
            //当超时发货次数小于3次时，不扣除处罚金
            if($shop_data['send_out_num']<$send_out_num_max){
                $shop_fine = 0;
                $shop_commission = 0;
                $shop_balance = 0;
            }
            // 写入商家财务账单明细
            Db::name('shop_detail')->insert([
                'time' => time(),
                'de_type' => 2,
                'zc_type' => 3,
                'price' => $shop_fine,
                'balance' => $shop_balance,
                'commission' => $shop_commission,
                'table' => 'order',
                'table_id' => $item['id'],
                'shop_id' => $item['shop_id'],
                'wat_id' => $shop_wallet['id'],
                'before_price' => $shop_wallet['total_balance'],
                'now_price' => $shop_wallet['total_balance']-$shop_fine,
                'remark' => $remark,
            ]);
            // 更新商家余额
            if($shop_fine>0){
                Db::name('shop_wallet')->where(['id'=>$shop_wallet['id']])->update(['total_balance'=>$shop_wallet['total_balance']-$shop_fine]);
                if($shop_balance>0){
                    Db::name('shop_wallet')->where(['id'=>$shop_wallet['id']])->update(['balance'=>$shop_wallet['balance']-$shop_balance]);
                }
                if($shop_commission>0){
                    Db::name('shop_wallet')->where(['id'=>$shop_wallet['id']])->update(['commission'=>$shop_wallet['commission']-$shop_commission]);
                }
            }
//            }
            Db::name('shops')->where(['id'=>$item['shop_id']])->setInc('send_out_num',1);
            $count++;
            $send_out = date('Y-m-d H:i:s',$item['send_out']);
            print "order_id:{$item['id']}--{$send_out}--{$count}\n";
        }
    }

    //订单超时提醒app推送
    public function orderTimeoutNotify()
    {
        $time = time() + 3600;
        $list = Db::name('order')
            ->where('state',1)
            ->where('fh_status',0)
            ->where('send_out','<', $time)
            ->where('is_send_out',0)
            ->where('shouhou', 0)
            ->where('send_out_notify', 0)
            ->select();

        foreach ($list as $item) {
            $user_id = Db::name('member')->where('shop_id', $item['shop_id'])->value('id');
            NotificationService::sendAppNotificationToSellerByUserId([
                'user_id' => $user_id,
                'title' => 'Nhắc nhở đơn hàng quá thời gian',
                'body' => 'Đơn hàng của bạn sắp hết thời gian, vui lòng gửi hàng càng sớm càng tốt!',
            ]);
            Db::name('order')->where('id', $item['id'])->update(['send_out_notify' => 1]);
        }
    }
}
