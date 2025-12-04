<?php

namespace app\shopapi\controller;

use app\Service\OrderService;
use think\Db;

class Payment extends Common{

    //商家余额支付
    public function balance(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.order_number') || !input('post.paypwd')){
            datamsg(400,'参数错误');
        }
        $order_number = input('post.order_number');//订单号
        $paypwd = input('post.paypwd');//支付密码
        $type = input('post.type');//支付密码

        $info = Db::name('order_purchase')
            ->where(['order_number'=>$order_number,'shop_id'=>$shopId,'state'=>0])
            ->find();
        if (empty($info)){
            datamsg(400,'订单信息错误');
        }

        if ($type == 1) {//商家余额支付
            $shop_info   = Db::name('shop_admin')->where('shop_id', $shopId)->find();
            if ($shop_info['paypwd'] === '') {
                datamsg(400, '请先设置支付密码');
            }
            if ($shop_info['paypwd'] != pwdEncrypt($paypwd)) {
                datamsg(400, '支付密码错误');
            }
        } elseif ($type == 2) {//进货平台余额
            $user = Db::name('user')->where('shop_id', $shopId)->find();
            if ($user['paypwd'] === '') {
                datamsg(400, '请先设置支付密码');
            }
            if ($user['paypwd'] != pwdEncrypt($paypwd)) {
                datamsg(400, '支付密码错误');
            }
        }
//        //是否超时发货
//        $order_config = Db::name('order_timeout')->where('id',1)->find();
//        $order_info = Db::name('order')->where('id',$info['order_id'])->find();
//        if ($order_info['send_out'] < time()){
//            //超时发货罚款
//            $deduct = empty($order_config['send_timeout']) ? 1 : $order_config['send_timeout'];
//            $fine = round($order_info['total_price'] * ($deduct / 100),2);
//            if (!empty($order_config['send_timeout_max']) && $fine > $order_config['send_timeout_max']){
//                $fine = $order_config['send_timeout_max'];
//            }
//            if (!empty($order_config['send_timeout_min']) && $fine < $order_config['send_timeout_min']){
//                $fine = $order_config['send_timeout_min'];
//            }
//        }

        // 启动事务
        Db::startTrans();
        try {
            if($type==1){
                $shop_wallet = Db::name('shop_wallet')->where('shop_id',$shopId)->find();
                if (empty($shop_wallet) || $shop_wallet['total_balance'] < $info['total_price']){
                    Db::rollback();
                    datamsg(400,'余额不足');
                }
                //减少商家余额
                Db::name('shop_wallet')->where('shop_id',$shopId)->setDec('total_balance',$info['total_price']);
                //优先扣除余额,余额不够扣除佣金
                if ($shop_wallet['balance'] >= $info['total_price']){
                    Db::name('shop_wallet')->where('shop_id',$shopId)->setDec('balance',$info['total_price']);
                }else{
                    $deduct = $info['total_price'] - $shop_wallet['balance'];
                    Db::name('shop_wallet')->where('shop_id',$shopId)->update(['balance'=>0]);
                    Db::name('shop_wallet')->where('shop_id',$shopId)->setDec('commission',$deduct);
                }
                //添加商家余额变更记录
                Db::name('shop_detail')->insert([
                    'de_type'=>2,
                    'zc_type'=>2,
                    'price'=>$info['total_price'],
                    'table'=>'order_purchase',
                    'table_id'=>$info['id'],
                    'shop_id'=>$shopId,
                    'wat_id'=>$shop_wallet['id'],
                    'before_price'=>$shop_wallet['total_balance'],
                    'now_price'=>$shop_wallet['total_balance'] - $info['total_price'],
                    'time'=>time(),
                ]);
            }else{
                $user_wallet_data = Db::name('user')->where('shop_id',$shopId)->find();
                if ( $user_wallet_data['balance'] < $info['total_price']){
                    Db::rollback();
                    datamsg(400,'采购平台余额不足');
                }
                //添加采购平台余额变更记录
                Db::name('user_balance')->insert([
                    'uid'=>$user_wallet_data['id'],
                    'amount'=>$info['total_price'],
                    'old_balance'=>$user_wallet_data['balance'],
                    'new_balance'=>$user_wallet_data['balance'] - $info['total_price'],
                    'status'=>2,
                    'type'=>7,
                    'table'=>'order_purchase',
                    'table_id'=>$info['id'],
                    'create_time'=>time(),
                ]);
                //更新采购平台余额
                Db::name('user')->where('shop_id',$shopId)->update(['balance'=>$user_wallet_data['balance']-$info['total_price']]);
            }

            //平台最晚发货时间
            $send_time = empty($order_config['purchase_send_timeout']) ? 72 : $order_config['purchase_send_timeout'];
            $send_time = $send_time * 3600;

            //自动确认收货时间
            $zdsh_time = empty($order_config['order_confirm']) ? 10 : $order_config['order_confirm'];
            $zdsh_time = $zdsh_time * 86400;

            $order = Db::name('order')->where('id',$info['order_id'])->find();
            //订单结算金额
            $settle_amount = OrderService::getSettleAmount($order);

            //更改订单状态
            Db::name('order_purchase')->where('id',$info['id'])->update([
                'state'=>1,
                'zf_type'=>$type,
                'pay_time'=>time(),
                'send_time'=>time() + $send_time,
            ]);
            Db::name('order')->where('id',$info['order_id'])->update([
                'fh_status'=>1,
                'fh_time'=>time(),
                'is_fine'=>empty($fine) ? 0 : 1,
                'fine'=>empty($fine) ? 0 : $fine,
                'zdsh_time'=>time() + $zdsh_time,
                'settle_amount' => $settle_amount,
            ]);

            $order_info = Db::name('order')->where('id',$info['order_id'])->find();
            $member_info = Db::name('member')->where('id',$order_info['user_id'])->find();
            if($member_info['push_client_id']){
                $pushModel = new \app\common\controller\Push();
                $message_data['title'] = 'Order Notice';
                $message_data['msg'] = 'Your order '.$order_info['ordernumber'].' has been shipped';
                $message_data['click_type'] = 'payload';
                $message_data['path'] = '/pagesC/order/allOrder';
                $res = $pushModel->send_message($member_info['push_client_id'],$message_data);
            }

            // 提交事务
            Db::commit();

            datamsg(200, '支付成功', ['order_number'=>$order_number]);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '支付失败');
        }
    }

    public function onlinePay(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.order_number') || input('post.type')!=3){
            datamsg(400,'参数错误');
        }
        $order_number = input('post.order_number');//订单号

        $info = Db::name('order_purchase')
            ->where(['order_number'=>$order_number,'shop_id'=>$shopId,'state'=>0])
            ->find();
        if (empty($info)){
            datamsg(400,'订单信息错误');
        }
        //发起支付
        $payModel = new \app\common\controller\Pay();
        $res_pay = $payModel->createPay($order_number,$info['total_price'],$info['shop_id'], 'https://m.muamau.com/my?name=MyAccount');
        if ($res_pay['code'] == '000' && !empty($res_pay['checkoutUrl'])){
            datamsg(200,'成功',['pay_url'=>$res_pay['checkoutUrl']]);
        }else{
            datamsg(400,'失败',$res_pay);
        }
    }
}
