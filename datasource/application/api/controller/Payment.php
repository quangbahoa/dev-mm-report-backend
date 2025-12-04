<?php

namespace app\api\controller;

use app\api\model\GoodsShop;
use app\api\model\Member;
use app\api\model\Order;
use app\api\model\OrderTimeout;
use app\api\model\OrderZong;
use app\api\validate\Payment as PaymentValidate;
use app\Service\LockService;
use app\Service\Notification\NotificationService;
use app\Service\MailerService;
use app\Service\MemberBalanceService;
use app\Service\OrderService;
use app\Service\PayForGPayService;
use app\Service\PayForNinePayService;
use app\Service\UserService;
use think\Db;
use think\Log;

class Payment extends Common
{
    /**
     * 余额支付
     *
     * @input('order_number') 订单号
     * @input('paypwd') 支付密码
     * @return void
     */
    public function balance()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $uid = (int)$tokenRes['user_id'];

        $lock_key = 'payment:balance:' . $uid;
        LockService::checkLock($lock_key, 3);

        $validate = new PaymentValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $orderNumber = trim(input('post.order_number'));
        $payPassword = trim(input('post.paypwd'));

        // 检查支付密码
        $member = (function () use ($uid, $payPassword) {
            $member = Member::fetchByID($uid);
            if (!$member) {
                datamsg(400, '用户信息错误');
            }
            if (!$member->checkPayPassword($payPassword)) {
                datamsg(400, '支付密码错误');
            }

            return $member;
        })();

        Db::startTrans();
        try {
            // 处理 orderZong
            $orderZong = (function () use ($uid, $orderNumber) {
                /** @var OrderZong $orderZong */
                $orderZong = OrderZong::newModelQuery()
                    ->where('user_id', $uid)
                    ->where('order_number', $orderNumber)
                    ->lock(true)
                    ->find();

                if ($orderZong === null) {
                    Db::rollback();
                    datamsg(400, '订单信息错误');
                }

                try {
                    $orderZong->pay(OrderZong::ZF_TYPE_BALANCE);
                    $orderZong->save();
                } catch (\Exception $e) {
                    Db::rollback();
                    datamsg(400, '订单信息错误');
                }

                return $orderZong;
            })();

            // 余额支付
            try {
                MemberBalanceService::orderConsume($uid, $orderZong->id, $orderZong->total_price);
            } catch (\Exception $e) {
                Db::rollback();
                datamsg(400, '支付失败');
            }

            // 处理 orders
            $orders = (function () use ($orderZong) {
                /** @var Order[] $orders */
                $orders = Order::newModelQuery()
                    ->with(Order::RELATION_ORDER_GOODS)
                    ->where('zong_id', $orderZong->id)
                    ->lock(true)
                    ->select();
                if (empty($orders)) {
                    Db::rollback();
                    datamsg(400, '订单信息错误');
                }

                // 检查商品状态
                $goodsFetcher = GoodsShop::createIDFetcher(
                    ...array_map(fn(Order $order) => $order->order_goods->goods_shop_id, $orders)
                )
                    ->with([
                        GoodsShop::RELATION_GOODS => [GoodsShop::RELATION_GOODS_OPTIONS],
                        GoodsShop::RELATION_GOODS_OPTION_SHOPS,
                        GoodsShop::RELATION_GOODS_SHOP_STOCKS
                    ]);

                foreach ($orders as $order) {
                    $goods = $goodsFetcher->fetch($order->order_goods->goods_shop_id);
                    // 检查商品是否存在\检查商品规格
                    if (!$goods && !$goods->checkSpecAttr($order->order_goods->goods_spec_attr)) {
                        Db::rollback();
                        datamsg(400, '产品已不存在');
                    }
                }

                $shopSendTimeoutSeconds = OrderTimeout::shopSendTimeoutSeconds();
                try {
                    foreach ($orders as $order) {
                        $order->pay(Order::ZF_TYPE_BALANCE);
                        $order->setSendTimeout(time() + $shopSendTimeoutSeconds);

                        $order->save();
                    }
                } catch (\Exception $e) {
                    Db::rollback();
                    datamsg(400, '订单信息错误');
                }

                return $orders;
            })();

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            datamsg(400, '支付失败');
        }

        try {
            if ($member->hasBoundEmail()) {
                foreach ($orders as $order) {
                    MailerService::sendOrderPaid($member->getEmail(), $order);
                }
            }
        } catch (\Exception $e) {
            Log::notice($e);
        }

        // TODO app推送
        try {
            foreach ($orders as $order) {
                $orderGoods = Db::name('order_goods')->where('order_id', $order['id'])->select();
                $items      = [];
                foreach ($orderGoods as $goods) {
                    $items[] = [
                        'item_id'   => (string)$goods['goods_shop_id'],
                        'item_name' => $goods['goods_name'],
                        'quantity'  => (string)$goods['goods_num'],
                        'price'     => (string)$goods['price'],
                    ];
                }
                $data = [
                    'event'          => 'purchase',
                    'currency'       => 'VND',
                    'transaction_id' => $order['ordernumber'],
                    'value'          => (string)$order['total_price'],
                    'items'          => json_encode($items, JSON_UNESCAPED_UNICODE),
                ];
                //支付成功app推送
                NotificationService::sendAppNotificationByUserId([
                    'user_id' => $uid,
                    'title' => 'Đã thanh toán thành công',
                    'body' => 'Bạn đã thanh toán thành công! Đơn hàng của bạn đã được xác nhận, chúng tôi đang nhanh chóng chuẩn bị hàng cho bạn!'
                ], $data);
            }
        } catch (\Exception $e) {
            Log::notice($e);
        }

        datamsg(200, '支付成功', ['order_number' => $orderZong->order_number]);
    }

    public function CodPay()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else { // 成功则返回$userId
            $uid = $tokenRes['user_id'];
        }

        if (!input('post.order_number')) {
            datamsg(400, '参数错误');
        }
        $order_number = input('post.order_number');//订单号
        $can_cod      = OrderService::checkCOD($order_number);
        if ($can_cod == false) {
            datamsg(400, '该订单不支持货到付款');
        }
        if (UserService::isPhoneVerified($uid) == false){
            datamsg(400, '该订单不支持货到付款');
        }

        $zong_info  = Db::name('order_zong')
            ->where(['order_number' => $order_number, 'user_id' => $uid, 'state' => 0])
            ->where('time_out', '>=', time())
            ->find();
        $order_id   = Db::name('order')->where('zong_id', $zong_info['id'])->value('id');
        $goods_info = Db::name('order_goods')->where('order_id', $order_id)->find();
        if (empty($zong_info) || empty($order_id) || empty($goods_info)) {
            datamsg(400, '订单信息错误');
        }

        // 启动事务
        Db::startTrans();
        try {
            //更改订单状态
            Db::name('order_zong')->where('id', $zong_info['id'])->update([
                'state'    => 1,
                'zf_type'  => 3,
                'pay_time' => time(),
            ]);
            //商家最晚发货时间
            $send_out = Db::name('order_timeout')->where('id', 1)->value('shop_send_timeout');
            if (empty($send_out)) {
                $send_out = 72;
            }
            Db::name('order')->where(['user_id' => $uid, 'zong_id' => $zong_info['id']])->update([
                'state'    => 1,
                'zf_type'  => 3,
                'pay_time' => time(),
                'send_out' => time() + ($send_out * 3600),
            ]);

            //增加商品销量
//            Db::name('goods_shop')
//                ->where('id',$goods_info['goods_shop_id'])
//                ->setInc('sale',$goods_info['goods_num']);
//            Db::name('goods')
//                ->where('id',$goods_info['goods_id'])
//                ->setInc('sale_num',$goods_info['goods_num']);
            // 提交事务
            Db::commit();

            //支付成功app推送
            $orders = Db::name('order')->where(['zong_id' => $zong_info['id']])->select();
            try {
                foreach ($orders as $order) {
                    $orderGoods = Db::name('order_goods')->where('order_id', $order['id'])->select();
                    $items      = [];
                    foreach ($orderGoods as $goods) {
                        $items[] = [
                            'item_id'   => (string)$goods['goods_shop_id'],
                            'item_name' => $goods['goods_name'],
                            'quantity'  => (string)$goods['goods_num'],
                            'price'     => (string)$goods['price'],
                        ];
                    }
                    $data = [
                        'event'          => 'purchase',
                        'currency'       => 'VND',
                        'transaction_id' => $order['ordernumber'],
                        'value'          => (string)$order['total_price'],
                        'items'          => json_encode($items, JSON_UNESCAPED_UNICODE),
                    ];
                    //支付成功app推送
                    NotificationService::sendAppNotificationByUserId([
                        'user_id' => $uid,
                        'title' => 'Đã thanh toán thành công',
                        'body' => 'Bạn đã thanh toán thành công! Đơn hàng của bạn đã được xác nhận, chúng tôi đang nhanh chóng chuẩn bị hàng cho bạn!'
                    ], $data);
                }
            } catch (\Exception $e) {
                Log::notice($e);
            }

            datamsg(200, '支付成功', ['order_number' => $order_number]);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '支付失败', $e->getMessage());
        }
    }

    public function onlinePay()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $uid = $tokenRes['user_id'];

        $order_number = input('post.order_number');//订单号
        $pay_type     = input('post.pay_type');
        if (!$order_number) {
            datamsg(400, '参数错误');
        }


        $zong_info  = Db::name('order_zong')
            ->where(['order_number' => $order_number, 'user_id' => $uid, 'state' => 0])
            ->where('time_out', '>=', time())
            ->find();
        $order_id   = Db::name('order')->where('zong_id', $zong_info['id'])->value('id');
        $goods_info = Db::name('order_goods')->where('order_id', $order_id)->find();
        if (empty($zong_info) || empty($order_id) || empty($goods_info)) {
            datamsg(400, '订单信息错误');
        }

        //检查订单产品是否可购买
        OrderService::checkOrderGoodsStatus($zong_info['id']);

        $pay_type = Db::name('pay_type')->where('id', $pay_type)->find();
        if ($pay_type == null) {
            datamsg(400, '支付方式错误');
        }
        //发起支付
        $return_url = 'https://www.muamau.com/my?name=MyOrder';
        if (input('post.return_url')) {
            $return_url = input('post.return_url');
        }
        if ($pay_type['channel'] == 'alepay') {
            $payModel = new \app\common\controller\Pay();
            $res_pay  = $payModel->createPay($order_number, $zong_info['total_price'], $zong_info['user_id'], $return_url);
            if ($res_pay['code'] == '000' && !empty($res_pay['checkoutUrl'])) {
                //TODO 暂时修改
                Db::name('order_zong')->where('id', $zong_info['id'])->update(['zf_type' => 2]);
                Db::name('order')->where('zong_id', $zong_info['id'])->update(['zf_type' => 2]);
                datamsg(200, '成功', ['pay_url' => $res_pay['checkoutUrl']]);
            }
            datamsg(400, '失败', $res_pay);
        } else if ($pay_type['channel'] == '9pay') {
            //TODO 暂时修改
            Db::name('order_zong')->where('id', $zong_info['id'])->update(['zf_type' => 4]);
            Db::name('order')->where('zong_id', $zong_info['id'])->update(['zf_type' => 4]);
            $payService = new PayForNinePayService();
            $pay_url    = $payService->pay([
                'order_id'   => $zong_info['id'],
                'user_id'    => $zong_info['user_id'],
                'amount'     => $zong_info['total_price'],
                'back_url'   => $return_url,
                'order_type' => 'order_zong',
            ]);
            datamsg(200, '成功', ['pay_url' => $pay_url]);
        } else if ($pay_type['channel'] == 'gpay') {
            //TODO 暂时修改
            Db::name('order_zong')->where('id', $zong_info['id'])->update(['zf_type' => 5]);
            Db::name('order')->where('zong_id', $zong_info['id'])->update(['zf_type' => 5]);
            $payService = new PayForGPayService();
            $pay_url    = $payService->pay($order_number, $zong_info['total_price'], $return_url);
            datamsg(200, '成功', ['pay_url' => $pay_url]);
        }
        datamsg(400, '支付方式错误');
    }

    public function getOrderStatus()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else { // 成功则返回$userId
            $uid = $tokenRes['user_id'];
        }

        $order_number = input('post.order_number');
        $type         = input('post.type');
        if ($type == 'order') {
            $order_info = Db::name('order_zong')->where(['order_number' => $order_number, 'user_id' => $uid])->find();
            if ($order_info) {
                api_return(['pay_status' => $order_info['state']]);
            }
            api_return(['pay_status' => false]);
        }
        api_throw();
    }
}
