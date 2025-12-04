<?php

namespace app\Service;

use app\api\model\Goods as GoodsModel;
use app\api\model\GoodsOption;
use app\Service\Notification\NotificationService;
use think\Db;

class OrderService
{
    /**
     * 更新订单并推送消息
     *
     * @param int $orderId 订单ID
     * @param string $psName 物流名称
     * @param string $psNum 物流编号
     * @return array 返回操作结果
     */
    public function updateOrderAndNotify($orderId, $psName, $psNum, $order_config)
    {
        // 启动事务
        Db::startTrans();
        try {
            // 更新订单信息
            // Db::name('order')->where('id', $orderId)->update(['fh_status' => 1, 'fh_time' => time()]);

            // #BUG25-2-19-1-6 自动签收的设定：商家发货之后部分买家会自动签收，部分买家在过了签收期之后还不会签收；
            // https://qsgh283dwmmi.sg.larksuite.com/record/Ync1ryjXbe3gIdcdi0klfLaggje
            //订单结算金额
            $order = Db::name('order')->where('id', $orderId)->find();

            //物流未填写不计算自动收货时间
            $zdsh_time = 0;
            if ($psName != null && $psNum != null) {
                $zdsh_time = self::zdshTime()->getTimestamp();
                // 增加订单物流
                $order_wuliu_id = Db::name('order_wuliu')->insertGetId([
                    'ps_name'  => $psName,
                    'ps_num'   => $psNum,
                    'order_id' => $orderId,
                ]);
            }

            $order_update = [
                'fh_status' => 1,
                'fh_time'   => time(),
                'zdsh_time' => $zdsh_time,
            ];

            //第一次计算，后面重复发货不计算
            if ($order['fh_time'] == 0) {
                $settle_amount = OrderService::getSettleAmount($order);
                //是否超时发货
                if ($order['send_out'] < time()) {
                    //超时发货罚款
                    $deduct = empty($order_config['send_timeout']) ? 1 : $order_config['send_timeout'];
                    $fine   = round($order['total_price'] * ($deduct / 100), 2);
                    if (!empty($order_config['send_timeout_max']) && $fine > $order_config['send_timeout_max']) {
                        $fine = $order_config['send_timeout_max'];
                    }
                    if (!empty($order_config['send_timeout_min']) && $fine < $order_config['send_timeout_min']) {
                        $fine = $order_config['send_timeout_min'];
                    }
                }
                $order_update['is_fine'] = empty($fine) ? 0 : 1;
                $order_update['fine'] = empty($fine) ? 0 : $fine;
                $order_update['settle_amount'] = $settle_amount;
            }

            Db::name('order')
                ->where('id', $orderId)
                ->update($order_update);

            //cod直接结算
            if ($order['zf_type'] == OrderPayService::PAY_TYPE_COD){
                OrderService::orderSettle($order);
            }

            // 提交事务
            Db::commit();

            //商家发货app推送
            NotificationService::sendAppNotificationByUserId([
                'user_id' => $order['user_id'],
                'title' => 'Đơn hàng của bạn đã được giao đi',
                'body' => 'Người bán đã gửi hàng, đơn hàng đang được vận chuyển. Vui lòng chờ đợi, bạn có thể kiểm tra thông tin vận chuyển trong chi tiết đơn hàng.'
            ]);

            if (!empty(session('shopsh_id'))) {
                $result = $this->addOrderWuliuLog(['id' => $order_wuliu_id, 'ps_name' => $psName, 'ps_num' => $psNum], session('shopsh_id'), 'seller', 0, session('shopsh_name'));
            } elseif (!empty(session('admin_id'))) {
                $result = $this->addOrderWuliuLog(['id' => $order_wuliu_id, 'ps_name' => $psName, 'ps_num' => $psNum], session('admin_id'), 'system', 0);
            }

            return ['status' => 1, 'mess' => '成功'];
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            return ['status' => 0, 'mess' => '失败', 'error' => $e->getMessage()];
        }
    }

    /**
     * 自动收货时间
     * @param \DateTimeImmutable|null $fhTime
     * @return \DateTimeImmutable
     * @throws \DateMalformedStringException
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    private static function zdshTime(\DateTimeImmutable $fhTime = null): \DateTimeImmutable
    {
        if ($fhTime === null) {
            $fhTime = new \DateTimeImmutable();
        }

        // 自动收货时间
        $order_config = Db::name('order_timeout')->where('id', 1)->find();
        if (isset($order_config['order_confirm']) && is_numeric($order_config['order_confirm']) && (int)$order_config['order_confirm'] > 0) {
            return $fhTime->modify('+' . (int)$order_config['order_confirm'] * 60 * 60 * 24 . ' second');
        }

        return $fhTime->modify('+7 day');
    }

    public static function unpaidOrderCancellation($order_id, $user_id)
    {
        $order = Db::name('order')
            ->lock(true)
            ->where('id', $order_id)
            ->where('user_id', $user_id)
            ->where('time_out', '<=', time())
            ->where('state', 0)
            ->where('order_status', 0)
            ->find();
        if ($order) {
            Db::name('order')->update(['order_status' => 3, 'can_time' => time(), 'id' => $order['id']]);
            Db::name('order_zong')->update(['state' => 2, 'id' => $order['zong_id']]);
            Db::name('order_goods')->update(['th_status' => 9, 'id' => $order['id']]);
            $orgoodres = Db::name('order_goods')
                ->where('order_id', $order['id'])
                ->field('id,goods_id,order_id,goods_attr_id,goods_num,shop_id')
                ->find();
            //退回库存
            Db::name('goods')->where('id', $orgoodres['goods_id'])->setInc('total', $orgoodres['goods_num']);
            if (!empty($orgoodres['goods_attr_id'])) {
                // Db::name('goods_option')->where('specs', $orgoodres['goods_attr_id'])->setInc('stock', $orgoodres['num']);
                $goods_options = (new GoodsOption())->getGoodsOption($orgoodres['goods_id'], $orgoodres['goods_attr_id']);
                Db::name('goods_option')->where('id', $goods_options['id'])->setInc('stock', $orgoodres['goods_num']);
                unset($goods_options);

            }
        }
    }


    /**
     * 订单是否支持货到付款
     *
     * @param $order_number
     * @return bool
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function checkCOD($order_number)
    {
        $can_cod    = true;
        $order_zong = Db::name('order_zong')->where('order_number', $order_number)->find();
//        if ($order_zong != null) {
//            $pending_order = Db::name('order')->where('user_id', $order_zong['user_id'])
//                ->where('zf_type', 3) // 货到付款
//                ->where('order_status', 0) //未确认收货
//                ->where('finish_time', '<', time())
//                ->column('total_price');
//            //最多只能2单cod
//            if (count($pending_order) >= 2) {
//                return false;
//            }
//            //cod总金额不能超过100w
//            if (array_sum($pending_order) + $order_zong['total_price'] >= 1000000) {
//                return false;
//            }
            $orders = Db::name('order')->where('zong_id', $order_zong['id'])->column('id');
            foreach ($orders as $order_id) {
                $order_goods = Db::name('order_goods')->where('order_id', $order_id)->column('goods_id');
                foreach ($order_goods as $goods_id) {
                    $cod = Db::name('goods')->where('id', $goods_id)->value('can_cod');
                    if ($cod == 2) {
                        $can_cod = false;
                        break;
                    }
                }
            }
//        } else {
//            $can_cod = false;
//        }

        return $can_cod;
    }

    //运单记录
    public function addOrderWuliuLog($orderWuliu, $operatorId, $operatorType, $type, $operateName = '')
    {

        if ($operatorType == 'supplier') {
            $supplier    = Db::name('supplier')->where('id', $operatorId)->find();
            $operateName = $supplier['supplier_name'];
        } elseif ($operatorType == 'seller') {
            if ($operateName == '') {
                $operateName = Db::name('shops')->where('id', $operatorId)->value("shop_name");
            }
        } elseif ($operatorType == 'system') {
            $operateName = '系统管理员';
        }
        $data = [
            'order_wuliu_id' => $orderWuliu['id'],
            'operator_id'    => $operatorId,
            'operator_type'  => $operatorType,
            'ps_name'        => $orderWuliu['ps_name'],
            'ps_num'         => $orderWuliu['ps_num'],
            'operate_name'   => $operateName,
            'created_at'     => date('Y-m-d H:i:s'),
            'type'           => $type,
        ];
        // 执行插入操作
        try {
            $result = Db::name('order_wuliu_log')->insert($data);
            return $result > 0;
        } catch (\Exception $e) {
            // 记录错误日志
            \think\Log::error('添加运单记录失败：' . $e->getMessage());
            return false;
        }
    }

    /**
     * 获取订单结算金额 (冻结金额)
     *
     * @param $order
     * @param $refund_amount
     * @return mixed|string
     */
    public static function getSettleAmount($order, $refund_amount = 0)
    {
        if ($order['zf_type'] == OrderPayService::PAY_TYPE_COD) {
            //cod没有冻结金额
            return 0;
        }
        $service_rate = Db::name('shops')->where('id', $order['shop_id'])->value('service_rate');
        if ($service_rate <= 0 || $service_rate == null){
            $service_rate = Db::name('config')->where(['ename' => 'shop_service_rate'])->value('value');
        }

        $total_amount = $order['total_price'] - $refund_amount;
        $amount       = bcmul($service_rate / 100, $total_amount, 2);
        $service_fee = ceil($total_amount - $amount);

        //没有退款才计算佣金
        if ($refund_amount == 0) {
            $amount -= $order['invite_profit_amount'];
        }

        Db::name('order')->where('id', $order['id'])->update([
            'service_fee' => $service_fee,
        ]);
        return $amount;
    }

    public static function checkOrderGoodsStatus($order_zong_id)
    {
        $orders     = Db::name('order')->where('zong_id', $order_zong_id)->select();
        $goods_list = Db::name('order_goods')
            ->field('goods_id,goods_shop_id')
            ->whereIn('order_id', array_column($orders, 'id'))
            ->select();

        $goods_ids = array_unique(array_column($goods_list, 'goods_id'));

        $goods_count = Db::name('goods')
            ->whereIn('id', $goods_ids)
            ->where('checked', 1)
            ->where('is_recycle', 0)
            ->count();
        if ($goods_count != count($goods_ids)) {
            return api_throw('产品已不存在');
        }

        $goods_shop_ids = array_unique(array_column($goods_list, 'goods_shop_id'));

//        $goods_shop_count = Db::name('goods_shop')
//            ->whereIn('id', $goods_shop_ids)
//            ->where('status', 1)
//            ->count();
//        if ($goods_shop_count != count($goods_shop_ids)) {
//            return api_throw('产品已不存在');
//        }
        return true;
    }

    /**
     * 获取订单采购单价
     *
     * @param $goods
     * @param $orderGoods
     * @return array|bool|float|int|mixed|object|\stdClass|null
     */
    public static function getOrderPurchasePrice($goods, $orderGoods)
    {
        $price = $goods['shop_price'];
        if ($goods['hasoption'] == 1) {
            //多规格售价
            $goods_option = (new GoodsOption())->getGoodsOption($orderGoods['goods_id'], $orderGoods['goods_attr_id']);
            if ($goods_option != null) {
                $price = $goods_option['shop_price'];
            }
        }
        $price += GoodsModel::tax_price((float)$price, (float)$goods['tax_rate']);
        return $price;
    }

    //获取缩略图--单行
    public function thumbUrlRow($item, $field = 'goods_attr_id')
    {
        if (!empty($item[$field])) {
            $item['goods_attr_id'] = str_replace("_", ",", $item[$field]);
            $thumb = Db::name('goods_spec_item')->where('id', 'in', $item['goods_attr_id'])->whereNotNull('thumb')->value("thumb");
            if (!empty($thumb)) {
                $item['thumb_url'] = $thumb;
            }
        }
        return $item;
    }

    //获取缩略图
    public function thumbUrl($order_goods, $field = 'goods_attr_id')
    {
        foreach ($order_goods as $key => $item) {
            if (!empty($item[$field])) {
                $item['goods_attr_id'] = str_replace("_", ",", $item[$field]);
                $thumb = Db::name('goods_spec_item')->where('id', 'in', $item['goods_attr_id'])->whereNotNull('thumb')->value("thumb");
                if (!empty($thumb)) {
                    $item['thumb_url'] = $thumb;
                }
            }
            $order_goods[$key] = $item;
        }
        return $order_goods;
    }

    public function couponStr($couponStr)
    {
        $couponStr = str_replace("满", "-", $couponStr);
        $couponStr = str_replace("减", "-", $couponStr);
        $arr = explode("-", $couponStr);
        $returnStr = lang("满") . '₫' . number_format($arr[1], 0, ',', '.') . lang("减") . '₫' . number_format($arr[2], 0, ',', '.');
        return $returnStr;
    }

    /**
     * 获取订单结算金额 (冻结金额)
     *
     * @param $order
     * @param $refund_amount
     * @return mixed|string
     */
    public static function getSettleInfo($order, $refund_amount = 0)
    {
        $amount      = 0;
        $service_fee = 0;

        $service_rate = Db::name('config')->where(['ename' => 'shop_service_rate'])->value('value');
        $total_amount = $order['total_price'] - $refund_amount;
        $amount       = bcmul($service_rate / 100, $total_amount, 2);
        $service_fee  = $total_amount - $amount;

        //没有退款才计算佣金
        if ($refund_amount == 0) {
            $amount -= $order['invite_profit_amount'];
        }

        Db::name('order')->where('id', $order['id'])->update([
            'service_fee' => $service_fee,
        ]);


        if ($order['zf_type'] == OrderPayService::PAY_TYPE_COD) {
            //cod没有冻结金额
            $amount = 0;
        }

        return [
            'settle_amount'        => $amount,
            'service_fee'          => $service_fee,
            'service_rate'         => $service_rate,
            'invite_profit_amount' => $order['invite_profit_amount'],
        ];
    }

    public static function orderSettle($order)
    {
        if ($order['is_settle'] == 1) {
            return true;
        }

        $refund_amount = 0;
        $after_sale    = Db::name('order_after_sale')->where('order_id', $order['id'])->find();
        if ($after_sale != null) {
            $refund_amount = $after_sale['refund_amount'];
        }

        //结算信息
        $settle_info = self::getSettleInfo($order, $refund_amount);
        $service_fee = $settle_info['service_fee'];

        $order_update = [
            'is_settle' => 1,
        ];


        // 是否结算分享佣金，有售后就不结算
        if ($order['invite_code'] && $order['invite_profit_amount'] > 0) {
            $invite_member      = Db::name('member')->where(['recode' => $order['invite_code']])->find();
            $invite_user_amount = $settle_info['invite_profit_amount'];
            //增加用户余额
            Db::name('member')->where('id', $invite_member['id'])->setInc('balance', $invite_user_amount);
            //添加用户余额变更记录
            Db::name('balance_record')->insert([
                'create_time' => time(),
                'uid'         => $invite_member['id'],
                'amount'      => $invite_user_amount,
                'old_balance' => $invite_member['balance'],
                'new_balance' => $invite_member['balance'] + floatval($invite_user_amount),
                'status'      => 1,
                'type'        => 1,
                'table'       => 'order',
                'table_id'    => $order['id'],
            ]);
            //更新订单分佣状态
            $order_update['is_distribute'] = 1;
        }

        $orderNumber = 'DS' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);

        $order_settle_id = Db::name('order_settle')->insertGetId([
            'order_id'             => $order['id'],
            'order_number'         => $orderNumber,
            'shop_id'              => $order['shop_id'],
            'total_price'          => $order['total_price'],
            'rate'                 => $settle_info['service_rate'] / 100,
            'amount'               => $settle_info['settle_amount'],
            'fee'                  => $settle_info['service_fee'],
            'invite_profit_amount' => $settle_info['invite_profit_amount'],
            'addtime'              => time(),
        ]);

        Db::name('order')->where('id', $order['id'])->update($order_update);
        // 商家钱包
        $shop_wallet = Db::name('shop_wallet')->where(['shop_id' => $order['shop_id']])->find();

        //cod扣除商家手续费
        if ($order['zf_type'] == OrderPayService::PAY_TYPE_COD) {
            $deduct = min($service_fee, $shop_wallet['total_balance']);
            $shopWalletService = new ShopWalletService();
            if ($deduct > 0){
                $shopWalletService->decBalance($deduct, $order['shop_id'], 'order_settle', $order_settle_id);
            }


            //如果商家钱包余额不足，则扣除商家保证金
            if ($service_fee > $shop_wallet['total_balance']) {
                $amount = ShopService::decShopDepositToWallet($order['shop_id'], $service_fee - $shop_wallet['total_balance']);
                if ($amount > 0){
                    $shopWalletService->decBalance($amount, $order['shop_id'], 'order_settle', $order_settle_id);
                }
            }
        }
    }
}
