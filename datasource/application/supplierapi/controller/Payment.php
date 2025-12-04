<?php

namespace app\supplierapi\controller;

use app\Service\PayForGPayService;
use think\Db;
use think\Log;

class Payment extends Common{

    //用户余额支付
    public function balance(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.order_number') || !input('post.paypwd')){
            datamsg(400,'参数错误');
        }
        $order_number = input('post.order_number');//订单号
        $paypwd = input('post.paypwd');//支付密码

        $order_info = Db::name('user_order')
            ->where(['order_number'=>$order_number,'uid'=>$uid,'status'=>0])
            ->where('time_out','>=',time())
            ->find();
        if (empty($order_info)){
            datamsg(400,'订单信息错误');
        }

        $user_info = Db::name('user')->where('id',$uid)->find();
        if ($user_info['paypwd'] != pwdEncrypt($paypwd)){
            datamsg(401,'支付密码错误');
        }
        if ($user_info['balance'] < $order_info['total_price']){
            datamsg(400,'余额不足');
        }

        // 启动事务
        Db::startTrans();
        try {
            //减少用户余额
            Db::name('user')->where('id',$uid)->setDec('balance',$order_info['total_price']);

            //添加用户余额变更记录
            Db::name('user_balance')->insert([
                'uid'=>$uid,
                'amount'=>$order_info['total_price'],
                'old_balance'=>$user_info['balance'],
                'new_balance'=>$user_info['balance'] - $order_info['total_price'],
                'status'=>2,
                'type'=>1,
                'table'=>'user_order',
                'table_id'=>$order_info['id'],
                'create_time'=>time(),
            ]);

            //商家最晚发货时间
            $send_out = Db::name('order_timeout')->where('id',1)->value('shop_send_timeout');
            if (empty($send_out)){
                $send_out = 72;
            }

            //更改订单状态
            Db::name('user_order')->where('id',$order_info['id'])->update([
                'status'=>1,
                'zf_type'=>1,
                'pay_time'=>time(),
                'send_out'=>time() + ($send_out * 3600),
            ]);

            //增加商品销量
            $goods = Db::name('user_order_goods')->where('order_id',$order_info['id'])->find();
            if (!empty($goods)){
                Db::name('goods')
                    ->whereIn('id',$goods['goods_id'])
                    ->setInc('sale_num',$goods['goods_num']);
            }

            // 提交事务
            Db::commit();
            datamsg(200,'支付成功',['order_number'=>$order_number,'total_price'=>$order_info['total_price']]);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '支付失败',$e->getMessage());
        }
    }

    public function onlineRecharge(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){ // 400返回错误描述
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }
        // 成功则返回$userId
        $uid = $tokenRes['supplier_id'];

        if (!input('post.total_price') || !in_array(input('post.type'),[2])){
            datamsg(400,'缺少参数');
        }
        $currency_amount = input('post.total_price');
        $currency_symbol = $this->currency;
//        $total_price = $this->getMainCurrencyPrice($currency_amount,$this->currency);
        $total_price = abs($currency_amount);
        $type = input('post.type');
        $min_price = 10000;
        if($total_price<$min_price){
            datamsg(400,lang('最小充值金额为').$this->getCurrencyPrice($min_price,$this->currency));
        }
        $order_number = 'C' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
        $id = Db::name('user_recharge')->insertGetId([
            'uid'=>$uid,
            'order_number'=>$order_number,
            'total_price'=>$total_price,
            'currency_symbol'=>$currency_symbol,
            'currency_amount'=>$currency_amount,
            'type'=>$type,
            'add_time'=>time(),
        ]);


        if (input('post.pay_type') == 'gpay') {
            $payService = new PayForGPayService();
            $pay_url = $payService->pay([
                'order_id' => $id,
                'user_id' => $uid,
                'amount' => $total_price,
                'back_url' => 'https://www.bbcubest.com/my?name=Balance',
                'order_type' => 'user_recharge',
            ]);
            if (!empty($pay_url)) {
                datamsg(200, '成功', ['pay_url' => $pay_url]);
            } else {
                datamsg(400, '失败');
            }
        }else{
            //发起支付
            $payModel = new \app\common\controller\Pay();
            $res_pay = $payModel->createPay($order_number,$total_price,$uid, 'https://www.bbcubest.com/my?name=MyOrder');
            $pay_url=$res_pay['checkoutUrl'];
            if ($res_pay['code'] == '000' && !empty($pay_url)){
                datamsg(200,'成功',['pay_url'=>$pay_url]);
            }else{
                datamsg(400,'失败',$res_pay);
            }
        }

    }


    public function onlinePay()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.order_number')) {
            datamsg(400, '参数错误');
        }
        $order_number = input('post.order_number');//订单号

        $order_info = Db::name('user_order')
            ->where(['order_number' => $order_number, 'uid' => $uid, 'status' => 0])
            ->where('time_out', '>=', time())
            ->find();
        if (empty($order_info)) {
            datamsg(400, '订单信息错误');
        }

        $payService = new PayForGPayService();
        $pay_url = $payService->pay([
            'order_id' => $order_info['id'],
            'user_id' => $uid,
            'amount' => $order_info['total_price'],
            'back_url' => 'https://www.bbcubest.com/my?name=MyOrder',
            'order_type' => 'user_order',
        ]);
        datamsg(200, '成功', ['pay_url' => $pay_url]);
    }

}
