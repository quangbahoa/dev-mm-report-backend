<?php

namespace app\Service;

use app\Service\Notification\NotificationService;
use think\Db;
use think\Log;

class OrderPayService
{
    // 支付方式常量
    const PAY_TYPE_BALANCE = 1;       // 余额支付
    const PAY_TYPE_ONLINE = 2;        // 线上支付
    const PAY_TYPE_COD = 3;           // 货到付款


    /**
     * 订单支付成功处理
     *
     * @param $order_number
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function handleOrderZong($order_id, $result, $is_check_amount = true)
    {
        $order_info = Db::name('order_zong')->where(['state' => 0, 'id' => $order_id])->find();
        if (empty($order_info)) {
            return;
        }
        if ($is_check_amount == true){
            if ($order_info['total_price'] != $result['amount']) {
                return;
            }
        }


        Db::startTrans();
        try {
            // 更新订单状态
            $this->updateOrderStatus($order_info);

            // 更新商品销量
//            $this->updateGoodsSales($order_info['id']);

            // 提交事务
            Db::commit();

            //检查商品无库存自动下架
            GoodsService::autoUnpublish($order_info['goods_id']);

            // 发送邮件
            $this->sendOrderEmails($order_info);


            //支付成功app推送
            $orders = Db::name('order')->where(['zong_id' => $order_info['id']])->select();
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
                    'user_id' => $order['user_id'],
                    'title' => 'Đã thanh toán thành công',
                    'body' => 'Bạn đã thanh toán thành công! Đơn hàng của bạn đã được xác nhận, chúng tôi đang nhanh chóng chuẩn bị hàng cho bạn!'
                ], $data);
            }
        } catch (\Exception $e) {
            Db::rollback();
            Log::error('订单处理失败，订单号: '.$order_info['ordernumber'].', 错误信息: '.$e->getMessage());
        }
    }


    /**
     * 充值订单支付成功处理
     *
     * @param $order_id
     * @return void
     */
    public function handleRechargeOrder($order_id)
    {
        $order_info = Db::name('user_recharge')->where('id', $order_id)->find();
        if (empty($order_info)) {
            Log::info("充值订单处理失败，订单号：{$order_id}, 订单不存在");
            return false;
        }
        try {
            Db::startTrans();
            // 更新充值订单状态和用户余额
            Db::name('user_recharge')->where('id', $order_info['id'])->update([
                'status'   => 1,
                'pay_time' => time(),
                'examine'=>1
            ]);

            // 更新用户余额
            $user_info   = Db::name('user')->where('id', $order_info['uid'])->find();
            log::info("uid:".$user_info['id']."充值：".$user_info['balance']."_____total_price:".$order_info['total_price']);
            $new_balance = $user_info['balance'] + $order_info['total_price'];
            log::info("uid:".$user_info['id']."充值后：".$new_balance);
            Db::name('user')->where('id', $user_info['id'])->update(['balance' => $new_balance]);

            // 记录余额变更
            $id=Db::name('user_balance')->insertGetId([
                'uid'         => $user_info['id'],
                'amount'      => $order_info['total_price'],
                'old_balance' => $user_info['balance'],
                'new_balance' => $new_balance,
                'type'        => 4,  // 线上充值
                'table'       => 'user_recharge',
                'table_id'    => $order_info['id'],
                'create_time' => time(),
                'status'      => 1, // 收入
            ]);
            if ($id > 0) {
                Log::info("充值成功，订单号：{$order_id} —— $id ");
                Db::commit();
                return true;
            } else {
                Log::info("充值订单处理失败，订单号：{$order_id}  user_balance 失败");
                Db::rollback();
                return false;
            }
        } catch (\Exception $e) {
            Db::rollback();
            Log::info("充值订单处理失败，订单号：{$order_id}, 错误信息：{$e->getTraceAsString()}");
        }
        return false;
    }


    /**
     * 更新主订单和子订单状态
     *
     * @param $order_info
     * @return void
     * @throws \think\Exception
     * @throws \think\exception\PDOException
     */
    public function updateOrderStatus($order_info)
    {
        // 更新主订单和子订单状态
        Db::name('order_zong')->where('id', $order_info['id'])->update([
            'state'    => 1,
            'pay_time' => time(),
        ]);

        $send_out = Db::name('order_timeout')->where('id', 1)->value('shop_send_timeout') ?? 72;
        Db::name('order')->where(['user_id' => $order_info['user_id'], 'zong_id' => $order_info['id']])->update([
            'state'    => 1,
            'pay_time' => time(),
            'send_out' => time() + ($send_out * 3600),
        ]);
    }


    /**
     * 更新商品销量
     *
     * @param $zong_id
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function updateGoodsSales($zong_id)
    {
        $order_id   = Db::name('order')->where('zong_id', $zong_id)->value('id');
        $goods_info = Db::name('order_goods')->where('order_id', $order_id)->find();

        // 增加商品销量
        Db::name('goods_shop')->where('id', $goods_info['goods_shop_id'])->setInc('sale', $goods_info['goods_num']);
        Db::name('goods')->where('id', $goods_info['goods_id'])->setInc('sale_num', $goods_info['goods_num']);
    }


    /**
     * 订单支付成功发送邮件
     *
     * @param $order_info
     * @return void
     */
    public function sendOrderEmails($order_info)
    {
        try {
            $email       = Db::name('member')->where('id', (int)$order_info['user_id'])->value('email');
            $orders      = Db::name('order')->where('zong_id', $order_info['id'])->select();
            $order_goods = Db::name('order_goods')
                ->whereIn('order_id', array_column($orders, 'id'))
                ->column('goods_name, goods_num, price', 'order_id');

            foreach ($orders as $order) {
                send_email_order(
                    $email,
                    json_encode([
                        'ordernumber'   => $order['ordernumber'],
                        'create_date'   => date('d.m.Y'),
                        'memberName'    => $order['contacts'],
                        'phoneCode'     => '84',
                        'phoneNumber'   => $order['telephone'],
                        'address'       => $this->formatAddress($order),
                        'goodsName'     => $order_goods[$order['id']]['goods_name'] ?? '',
                        'goodsNum'      => $order_goods[$order['id']]['goods_num'] ?? '',
                        'currency'      => '₫',
                        'goodsPrice'    => isset($order_goods[$order['id']]['price']) ? number_format($order_goods[$order['id']]['price']) : '',
                        'goodsTotal'    => number_format($order['goods_price']),
                        'taxPrice'      => number_format($order['tax_price']),
                        'shippingPrice' => number_format($order['freight']),
                        'couponPrice'   => number_format($order['coupon_price']),
                        'totalPrice'    => number_format($order['total_price']),
                    ])
                );
            }
        } catch (\Exception $e) {
            Log::error("邮件发送失败，总订单号：{$order_info['id']}, 错误信息：{$e->getMessage()}");
        }
    }


    /**
     * 更新充值订单状态和用户余额
     *
     * @param $order_info
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function updateRechargeOrderStatus($order_info)
    {
        Db::name('user_recharge')->where('id', $order_info['id'])->update([
            'status'   => 1,
            'pay_time' => time(),
            'examine'=>1
        ]);

        // 更新用户余额
        $user_info   = Db::name('user')->where('id', $order_info['uid'])->find();
        $new_balance = $user_info['balance'] + $order_info['total_price'];

        Db::name('user')->where('uid', $user_info['id'])->update(['balance' => $new_balance]);

        // 记录余额变更
        Db::name('user_balance')->insert([
            'uid'         => $user_info['id'],
            'amount'      => $order_info['total_price'],
            'old_balance' => $user_info['balance'],
            'new_balance' => $new_balance,
            'type'        => 4,  // 线上充值
            'table'       => 'user_recharge',
            'table_id'    => $order_info['id'],
            'create_time' => time(),
            'status'      => 1, // 收入
        ]);
    }


    /**
     * 地址格式化
     *
     * @param $order
     * @return string
     */
    public function formatAddress($order)
    {
        return "{$order['address']}, {$order['area']}, {$order['city']}, {$order['province']}, {$order['country']}";
    }

    public function handleOrderPurchase($order_id, $result, $is_check_amount = true)
    {
        $order_info = Db::name('order_purchase_set')->where('id', $order_id)->find();
        if (empty($order_info)) {
            return  false;
        }
//        if ($is_check_amount == true){
//            if ($order_info['total_amount'] != $result['amount']) {
//                return;
//            }
//        }

        Db::startTrans();
        try {
            $order_purchase = Db::name('order_purchase')->where('order_set_id', $order_info['id'])->select();

            foreach ($order_purchase as $item) {
                //平台最晚发货时间
                $send_time = empty($order_config['purchase_send_timeout']) ? 72 : $order_config['purchase_send_timeout'];
                $send_time = $send_time * 3600;

                $order = Db::name('order')->where('id', $item['order_id'])->find();

                //自动确认收货时间
                $zdsh_time     = empty($order_config['order_confirm']) ? 7 : $order_config['order_confirm'];
                $zdsh_time     = $zdsh_time * 86400;
                $settle_amount = OrderService::getSettleAmount($order);

                //是否超时发货
                $order_config = Db::name('order_timeout')->where('id',1)->find();
                if ($order['send_out'] < time()) {
                    //超时发货罚款
                    $deduct = empty($order_config['send_timeout']) ? 1 : $order_config['send_timeout'];
                    $fine = round($order['total_price'] * ($deduct / 100),2);
                    if (!empty($order_config['send_timeout_max']) && $fine > $order_config['send_timeout_max']){
                        $fine = $order_config['send_timeout_max'];
                    }
                    if (!empty($order_config['send_timeout_min']) && $fine < $order_config['send_timeout_min']){
                        $fine = $order_config['send_timeout_min'];
                    }
                }


                //更改订单状态
                Db::name('order_purchase')->where('id', $item['id'])->update([
                    'state'     => 1,
                    'zf_type'   => 3,
                    'pay_time'  => time(),
                    'send_time' => time() + $send_time,
                ]);
                Db::name('order')->where('id', $order['id'])->update([
                    'fh_status'     => 1,
                    'fh_time'       => time(),
                    'is_fine'       => empty($fine) ? 0 : 1,
                    'fine'          => empty($fine) ? 0 : $fine,
                    'zdsh_time'     => time() + $zdsh_time,
                    'settle_amount' => $settle_amount,
                ]);

                //商家发货app推送
                NotificationService::sendAppNotificationByUserId([
                    'user_id' => $order['user_id'],
                    'title' => 'Đơn hàng của bạn đã được giao đi',
                    'body' => 'Người bán đã gửi hàng, đơn hàng đang được vận chuyển. Vui lòng chờ đợi, bạn có thể kiểm tra thông tin vận chuyển trong chi tiết đơn hàng.'
                ]);
            }


            Db::name('order_purchase_set')->where('id', $order_info['id'])->update([
                'pay_time' => time(),
                'order_status' => 2,
            ]);

            Db::commit();
            return true;
        } catch (\Exception $e) {
            Db::rollback();
            Log::error('订单处理失败，订单号: '.$order_info['ordernumber'].', 错误信息: '.$e->getMessage());
        }
        return false;
    }

    //囤货支付后回调
    public function handleStockUpOrder($order_id)
    {
        $order = Db::name('stock_up_order')->where(['id' => $order_id])->find();
        if (empty($order)) {
            return false;
        }
        try {
            Db::startTrans();
            $goodsDiscountService = new GoodsDiscountService();
            //更新订单状态
            $goodsDiscountService->updateOrderStatus($order_id, 2);
            //增加商家库存
            $sku = json_decode($order['stock_info'], true);
            $goodsDiscountService->storeShopStock($sku, $order_id, $order['shop_id'], $order['goods_id']);
            Db::commit();
            return true;
        } catch (\Exception $e) {
            Db::rollback();
            Log::error('囤货支付后回调 订单处理失败，订单号: ' . $order['order_no'] . ', 错误信息: ' . $e->getTraceAsString());
        }
        return false;
    }

    //购买bbcb商品后回调
    public function handleUserOrder($order_id)
    {
        $order = Db::name('user_order')->where(['id' => $order_id])->find();
        if (empty($order)) {
            return false;
        }
        try {
            Db::startTrans();
            //商家最晚发货时间
            $send_out = Db::name('order_timeout')->where('id', 1)->value('shop_send_timeout');
            if (empty($send_out)) {
                $send_out = 72;
            }
            //更改订单状态
            Db::name('user_order')->where('id', $order['id'])->update([
                'status' => 1,
                'zf_type' => 5, //G-Pay
                'pay_time' => time(),
                'send_out' => time() + ($send_out * 3600),
            ]);
            //增加商品销量
            $goods = Db::name('user_order_goods')->where('order_id', $order['id'])->find();
            if ($goods != null) {
                Db::name('goods')
                    ->where('id', $goods['goods_id'])
                    ->setInc('sale_num', $goods['goods_num']);
            }
            Db::commit();
            return true;
        } catch (\Exception $e) {
            Db::rollback();
            Log::error('购买bbcb商品后回调 订单处理失败，订单号: ' . $order['order_number'] . ', 错误信息: ' . $e->getTraceAsString());
        }
        return false;
    }

    //批量囤货支付后回调
    public function handleStockUpOrderSet($order_id)
    {
        $order_list = Db::name('stock_up_order')->where(['order_set_id' => $order_id])->select();
        $goodsDiscountService = new GoodsDiscountService();
        try {
            Db::startTrans();
            foreach ($order_list as $order) {
                //更新订单状态
                $goodsDiscountService->updateOrderStatus($order['id'], 2);
                //增加商家库存
                $sku = json_decode($order['stock_info'], true);
                $goodsDiscountService->storeShopStock($sku, $order['id'], $order['shop_id'], $order['goods_id']);
            }
            Db::commit();
            return true;
        } catch (\Exception $e) {
            Db::rollback();
            Log::error('批量囤货支付后回调 订单处理失败，订单号order_set_id: ' . $order_id. ', 错误信息: ' . $e->getTraceAsString());
        }
        return false;
    }
}
