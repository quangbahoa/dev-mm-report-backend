<?php

namespace app\Service;

use app\api\model\GoodsOption;
use app\api\model\Order;
use app\Service\Notification\NotificationService;
use app\internal\model\Exceptions\MemberInsufficientBalanceException;
use think\Db;

class AfterSaleService
{
    // 超时时间常量（单位：小时）
    const SELLER_HANDLE_TIMEOUT = 48;  // 卖家处理售后超时
    const BUYER_SHIP_TIMEOUT    = 72;     // 买家发货超时
    const SELLER_REFUND_TIMEOUT = 48;  // 卖家退款处理超时
    const TYPE_REFUND_ONLY      = 1;
    const TYPE_RETURN_REFUND    = 2;
    const TYPE                  = [
        self::TYPE_REFUND_ONLY   => '仅退款',
        self::TYPE_RETURN_REFUND => '退货退款',
    ];

    // 售后状态常量
    const STATUS_PENDING  = 1;  // 待审核
    const STATUS_APPROVED = 2;  // 同意
    const STATUS_REJECTED = 3;  // 拒绝
//    const STATUS_WAITING_RETURN = 4;  // 等待寄回
    const STATUS_SHIPPED   = 5;  // 已寄回
    const STATUS_COMPLETED = 6;  // 完成
    const STATUS_CLOSED    = 7;  // 关闭


    /**
     * 检查订单是否可以发起售后
     *
     * @param $order
     * @return bool
     */
    public static function checkIfCanApply($order)
    {
//        $order = Db::name('order')->where('id', $orderId)->find();
        if (!$order) {
            datamsg(400, '订单不存在');
        }

        //判断订单是否已申请售后
        $after_sale = Db::name('order_after_sale')->where('order_id', $order['id'])->find();
        if ($after_sale != null) {
            datamsg(400, '该订单已在售后中');
        }

        // 未发货订单，直接允许售后申请
        if ($order['fh_status'] == 0) {
            return true;
        }

        // 已发货订单，必须确认收货后才能申请
        if ($order['order_status'] != 1) {
            datamsg(400, '请先确认收货，再申请售后');
        }

        // 已收货订单，判断是否在售后期内
        if (time() > $order['finish_time']) {
            datamsg(400, '该订单已超过售后时间');
        }

        return true;
    }

    /**
     * 执行售后申请
     *
     * @param $data
     * @param $order
     * @return int|string
     */
    public function applyAfterSale($data, $order)
    {
        $autoRefund = $this->isAutoRefund($order); //是否自动退款

        $as_order_no = 'T' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);

        $order_goods      = $this->getOneOrderGoods($order['id']);
        $insertData       = array_merge($data, [
            'as_order_no'       => $as_order_no,
            'order_id'          => $order['id'],
            'user_id'           => $order['user_id'],
            'shop_id'           => $order['shop_id'],
            'goods_id'          => $order_goods['goods_id'],
            'goods_shop_id'     => $order_goods['goods_shop_id'],
            'refund_amount'     => $this->getRefundAmount($order, $data['goods_quantity'], $data['is_refund_fee']),
            'status'            => $autoRefund ? self::STATUS_COMPLETED : self::STATUS_PENDING, // 自动退款时状态设为退款成功
            'created_at'        => date('Y-m-d H:i:s'),
            'updated_at'        => date('Y-m-d H:i:s'),
            'goods_type'        => $order_goods['supplier_id'] > 0 ? 1 : 2,
            'original_quantity' => $data['goods_quantity'],
        ]);
        $insertData['id'] = Db::name('order_after_sale')->insertGetId($insertData);

        return $insertData;
    }


    /**
     * 自动处理超时的售后申请 (定时任务)
     */
    public function autoHandleTimeout()
    {
        $time = date('Y-m-d H:i:s', strtotime('-2 days'));

        // 仅退款超时未处理
        $refunds = Db::name('order_after_sale')
            ->where('status', 0)
            ->where('type', 1)
            ->where('created_at', '<=', $time)
            ->select();

        foreach ($refunds as $refund) {
            $this->agreeAfterSale($refund['id']); // 自动同意退款
        }

        // 退货退款超时未处理
        $returns = Db::name('order_after_sale')
            ->where('status', 0)
            ->where('type', 2)
            ->where('created_at', '<=', $time)
            ->select();

        foreach ($returns as $return) {
            $this->agreeAfterSale($return['id']); // 自动同意退货退款
        }
    }

    public function config()
    {
        $after_sale = Db::name('order_timeout')->where('id', 1)->value('order_after_sale');//商家审核过期时间
    }

    /**
     * 判断是否自动退款
     *
     * @param $order
     * @return bool
     */
    public function isAutoRefund($order)
    {
        return $order['fh_status'] == Order::FH_STATUS_UNSHIPPED && $order['state'] == Order::STATE_PAID;
    }

    /**
     * 退款到用户余额
     *
     * @param $user_id
     * @param $amount
     * @param $after_sale_id
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function refundToUserBalance($order, $user_id, $amount, $after_sale_id)
    {
        //cod订单未发货，不用退款
        if ($order['zf_type'] == OrderPayService::PAY_TYPE_COD) {
            if ($order['fh_status'] == 0) {
                return;
            }
        }
        MemberBalanceService::afterSaleRefund($user_id, $after_sale_id, $amount);
        // $memberInfo = Db::name('member')->where(['id' => $user_id])->find();
        // Db::name('balance_record')->insert([
        //     'create_time' => time(),
        //     'uid'         => $user_id,
        //     'amount'      => $amount,
        //     'old_balance' => $memberInfo['balance'],
        //     'new_balance' => $memberInfo['balance'] + $amount,
        //     'status'      => 1,
        //     'type'        => 2,
        //     'table'       => 'order_after_sale',
        //     'table_id'    => $after_sale_id,
        // ]);
        // Db::name('member')->where('id', $user_id)->setInc('balance', $amount);
    }

    /**
     * 获取所有售后状态
     *
     * @return array
     */
    public static function getAllStatuses()
    {
        return [
            self::STATUS_PENDING   => '待处理',
            self::STATUS_APPROVED  => '商品待寄回',
            self::STATUS_REJECTED  => '申请已拒绝',
//            self::STATUS_WAITING_RETURN => '商品待寄回',
            self::STATUS_SHIPPED   => '商品已寄回',
            self::STATUS_COMPLETED => '已完成',
            self::STATUS_CLOSED    => '已撤销',
        ];
    }

    /**
     * 获取单个状态名称
     *
     * @param int $status
     * @return string
     */
    public static function getStatusName($status)
    {
        $statuses = self::getAllStatuses();
        return $statuses[$status] ?? '未知状态';
    }

    /**
     * 获取退款金额
     *
     * @param $order
     * @param $goods_quantity
     * @return false|float
     */
    public function getRefundAmount($order, $goods_quantity, $is_refund_fee)
    {
        // 获取订单信息
        $order = Order::fetchByID($order['id']);
        if (!$order) {
            throw new \InvalidArgumentException('order not exists');
        }
        if ($goods_quantity > $order->order_goods->goods_num) {
            throw new \InvalidArgumentException('goods_quantity is invalid');
        }

        // 全部退款
        if ((int)$order->order_goods->goods_num === (int)$goods_quantity) {
            $goods_price     = $order->goods_price;  // 商品总价
            $shipping_fee    = $order->freight;      // 运费
            $tax             = $order->tax_price;    // 税费
            $discount_amount = $order->youhui_price; // 优惠金额
        } else {
            $goods_price     = $order->goods_price * ($goods_quantity / $order->order_goods->goods_num);  // 商品总价
            $shipping_fee    = $order->freight * ($goods_quantity / $order->order_goods->goods_num);      // 运费 按比例
            $tax             = $order->tax_price * ($goods_quantity / $order->order_goods->goods_num);    // 运费 按比例
            $discount_amount = $order->youhui_price * ($goods_quantity / $order->order_goods->goods_num); // 优惠金额 按比例
        }

        $price = $goods_price + $tax - $discount_amount;

        if ($is_refund_fee == 1) {
            $price += $shipping_fee;
        }

        return min(ceil($price), $order->total_price);
    }

    /**
     * 更新订单状态
     *
     * @param $order
     * @param $status
     * @param $type
     * @return void
     */
    public function updateAfterSaleAndOrderStatus($afterSale, $status, $type = 1)
    {
        switch ($status) {
            case self::STATUS_PENDING:
                Db::name('order')->where('id', $afterSale['order_id'])->update(['shouhou' => 1]);
                break;
            case self::STATUS_COMPLETED:
                $order = Db::name('order')->where('id', $afterSale['order_id'])->find();
                //如果已发货改完已结算，扣除冻结金额
                $order_update = [
                    'shouhou'              => 1,
                    'order_status'         => 3,
                    'invite_profit_amount' => 0,//退款后分销佣金清零
                    'settle_amount'        => OrderService::getSettleAmount($order, $afterSale['refund_amount']),
                ];
                $order_goods  = $this->getOneOrderGoods($order['id']);
                if ($order['fh_status'] == 1) {
                    //如果卖家发货，判断是否全部退款，如果全部退款，并且运费也退，则订单已结算
                    if ($order_goods['goods_num'] == $afterSale['goods_quantity'] && $afterSale['is_refund_fee'] == 1) {
                        $order_update['is_settle']     = 1;
                        $order_update['settle_amount'] = 0;
                    }
                }
                Db::name('order')->where('id', $afterSale['order_id'])->update($order_update);
                Db::name('order_after_sale')->where('id', $afterSale['id'])->update(['status' => $status, 'updated_at' => date('Y-m-d H:i:s'), 'completed_at' => date('Y-m-d H:i:s')]);


                //退库存
                $option_id = 0;
                if ($order_goods['goods_attr_id'] != '') {
                    $goods_option = (new GoodsOption())->getGoodsOption($order_goods['goods_id'], $order_goods['goods_attr_id']);
                    $option_id    = $goods_option['id'];
                }
                if ($order['supplier_id'] == 0 && $order['fh_status'] == 1) {
                    $order_purchase = Db::name('order_purchase')->where('order_id', $order['id'])->find();
                    $num            = $afterSale['goods_quantity'] - $order_purchase['use_stock_num'];
                    GoodsService::incStockForOrderShipped($order_goods['goods_id'], $num, $option_id);
                } else {
                    GoodsService::incStockForOrder($order['shop_id'], $order_goods['goods_id'], $afterSale['goods_quantity'], $option_id);
                }

                break;
            case self::STATUS_REJECTED:
            case self::STATUS_CLOSED:
//                Db::name('order')->where('id', $afterSale['order_id'])->update(['shouhou' => 0]);
                Db::name('order_after_sale')->where('id', $afterSale['id'])->update(['status' => $status, 'updated_at' => date('Y-m-d H:i:s'), 'completed_at' => date('Y-m-d H:i:s')]);
                break;
            case self::STATUS_APPROVED:
            case self::STATUS_SHIPPED:
                Db::name('order_after_sale')->where('id', $afterSale['id'])->update(['status' => $status, 'updated_at' => date('Y-m-d H:i:s')]);
                break;

        }


        //TODO 检查是否无用更新 是否删除
//        Db::name('order_goods')->where('order_id', $afterSale['order_id'])->update([
//            'th_status' => $status,
//            'status'    => $type,
//        ]);
    }

    /**
     * 添加售后操作记录
     *
     * @param int $afterSaleId 售后单ID
     * @param int $operatorType 操作人类型 (1=用户, 2=商家, 3=系统)
     * @param int $operatorId 操作人ID
     * @param string $action 操作动作
     * @param array $images 图片路径
     * @param array $extraData 额外参数（如拒绝理由、快递单号等）
     * @return bool
     */
    public function addAfterSaleLog($afterSale, $operatorType, $operatorId, $action, $images = [], $extraData = [])
    {

        // 生成操作详情文案
        $details = $this->generateDetails($afterSale, $operatorType, $action, $extraData);
        // 准备数据
        $data = [
            'after_sale_id' => $afterSale['id'],
            'operator_type' => $operatorType,
            'operator_id'   => $operatorId,
            'action'        => $action,
            'images'        => json_encode($images),
            'details'       => $details,
            'created_at'    => date('Y-m-d H:i:s'),
        ];

        // 执行插入操作
        try {
            $result = Db::name('order_after_sale_log')->insert($data);
            return $result > 0;
        } catch (\Exception $e) {
            // 记录错误日志
            \think\Log::error('添加售后操作记录失败：' . $e->getMessage());
            return false;
        }
    }

    /**
     * 生成操作记录的详情文案
     *
     * @param int $operatorType 操作人类型 (1=用户, 2=商家, 3=系统)
     * @param string $action 操作动作
     * @param array $extraData 额外参数（可选）
     * @return string
     */
    protected function generateDetails($afterSale, $operatorType, $action, $extraData = [])
    {
        // 定义售后类型和操作方类型常量，避免魔法字符串
        $isRefundOnly     = $afterSale['type'] == self::TYPE_REFUND_ONLY;
        $isSystemOperator = $operatorType == 'system';

        // 根据操作类型和状态生成文案
        switch ($action) {
            case self::STATUS_PENDING:
                return $isRefundOnly ?
                    '买家已申请仅退款，待商家处理' :
                    '买家已申请退货退款，待商家处理';

            case self::STATUS_APPROVED:
                return $isSystemOperator ?
                    '商家超时未处理，已自动通过，待买家寄回' :
                    '商家已同意，待买家寄回';

            case self::STATUS_REJECTED:
                return '商家拒绝退款，拒绝理由: ' . ($extraData['reason'] ?? '无理由');

            case self::STATUS_SHIPPED:
                $company    = $extraData['express_name'] ?? '未知运输公司';
                $trackingNo = $extraData['tracking_no'] ?? '无单号';
                return "买家已寄回产品，运输公司: {$company}:{$trackingNo}";

            case self::STATUS_COMPLETED:
                return $this->generateCompletedDetails($afterSale, $operatorType);

            case self::STATUS_CLOSED:
                return $isSystemOperator ?
                    '买家超时未寄出，售后自动取消' :
                    '买家已主动撤销，售后完成';

            case 'updateRefundAmount':
                return '退款信息修改为: ' . $extraData['refund_amount'];
            default:
                return '未知状态，请联系管理员';
        }


        // 根据 action 和操作类型生成文案
        switch ($action) {
            case self::STATUS_PENDING:
                if ($afterSale['type'] == self::TYPE_REFUND_ONLY) {
                    return '买家已申请仅退款，待商家处理';
                } else {
                    return '买家已申请退货退款，待商家处理';
                }
            case self::STATUS_APPROVED:
                if ($operatorType == 'system') {
                    return '商家超时未处理，已自动通过，待买家寄回';
                } else {
                    return '商家已同意，待买家寄回';
                }
            case self::STATUS_REJECTED:
                return '商家拒绝退款，拒绝理由: ' . $extraData['reason'];
            case self::STATUS_SHIPPED:
                return '买家已寄回产品，运输公司: ' . $extraData['express_company'] . ': ' . $extraData['express_no'];
            case self::STATUS_COMPLETED:
                $order = Db::name('order')->where('id', $afterSale['order_id'])->find();

                if ($operatorType == 'system') {
                    if ($order['fh_status'] == 0) {
                        if ('超时发货') {
                            return '商家超时未发货，订单已取消，已自动退款';
                        } else {
                            return '买家已申请退款并自动通过，订单已取消';
                        }
                    }
                    return '商家超时未处理，已自动退款';
                } else if ($operatorType == 'admin') {
                    return '平台已介入，已退款';
                } else {
                    return '商家已完成退款，售后完成';
                }
            case self::STATUS_CLOSED:
                if ($operatorType == 'system') {
                    return '买家超时未寄出，售后自动取消';
                }
                return '买家已主动撤销，售后完成';
        }
    }

    public function getOneOrderGoods($order_id)
    {
        return Db::name('order_goods')->where('order_id', $order_id)->find();
    }

    /**
     * 更新退款金额
     *
     * @param $afterSale
     * @param $goods_quantity
     * @param $is_refund_fee
     * @return void
     */
    public function updateRefundAmount($afterSale, $goods_quantity, $is_refund_fee)
    {
        $order         = Db::name('order')->where('id', $afterSale['order_id'])->find();
        $refund_amount = $this->getRefundAmount($order, $goods_quantity, $is_refund_fee);
        Db::name('order_after_sale')->where('id', $afterSale['id'])->update([
            'refund_amount'  => $refund_amount,
            'goods_quantity' => $goods_quantity,
            'is_refund_fee'  => $is_refund_fee,
        ]);
        return $refund_amount;
    }

    /**
     * 判断是否有修改退款金额
     *
     * @param $afterSale
     * @param $goods_quantity
     * @param $is_refund_fee
     * @return array|bool|mixed|\PDOStatement|string|\think\Model|null
     */
    public function checkRefundAmountModify($afterSale, $goods_quantity, $is_refund_fee)
    {
        $afterSale['is_update'] = false;
        if (($goods_quantity > 0 && $goods_quantity != $afterSale['goods_quantity']) ||
            $is_refund_fee != $afterSale['is_refund_fee']
        ) {
//            $order_goods = Db::name('order_goods')->where('order_id', $afterSale['order_id'])->find();

            // 如果退货数量大于订单商品数量，则取订单商品数量
            $goods_quantity = min($goods_quantity, $afterSale['original_quantity']);

            $afterSale['goods_quantity'] = $goods_quantity;

            $refund_amount = $this->updateRefundAmount($afterSale, $goods_quantity, $is_refund_fee);
            //重新获取信息
            $afterSale = Db::name('order_after_sale')->where('id', $afterSale['id'])->find();
            //添加操作记录
            $this->addAfterSaleLog($afterSale, 'seller', $afterSale['shop_id'], 'updateRefundAmount', [], [
                'goods_quantity' => $goods_quantity,
                'is_refund_fee'  => $is_refund_fee,
                'refund_amount'  => $refund_amount,
            ]);

            $afterSale['is_update'] = true;
        }
        return $afterSale;
    }

    /**
     * 添加退货物流信息
     *
     * @param $after_sale_id
     * @param $express_name
     * @param $tracking_no
     * @param $logistics_id
     * @return void
     */
    public function addExpressInfo($after_sale_id, $express_name, $tracking_no, $logistics_id = 0)
    {
        Db::name('tui_wuliu')->insert([
            'ps_name'       => $express_name,
            'ps_num'        => $tracking_no,
            'after_sale_id' => $after_sale_id,
            'logistics_id'  => $logistics_id,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
    }

    public static function isAdminOperable($afterSale, $with_message = false)
    {
        if (!in_array($afterSale['status'], [self::STATUS_REJECTED, self::STATUS_COMPLETED, self::STATUS_CLOSED])) {
            return $with_message ? datamsg(400, '当前申请状态不允许此操作') : false;
        }

        $log = Db::name('order_after_sale_log')->where('after_sale_id', $afterSale['id'])
            ->where('operator_type', 'admin')->find();
        if ($log != null) {
            return $with_message ? datamsg(400, '当前售后已处理，不能重复处理') : false;
        }
        return true;
    }

    // 处理 STATUS_COMPLETED 的逻辑
    private function generateCompletedDetails($afterSale, $operatorType)
    {
        $order            = Db::name('order')->where('id', $afterSale['order_id'])->find();
        $isSystemOperator = $operatorType == 'system';

        if ($isSystemOperator) {
            if ($order['fh_status'] == 0) {
                $is_timeout = $order['pay_time'] + 7 * 86400 < time();
                return $is_timeout ?
                    '商家超时未发货，订单已取消，已自动退款' :
                    '买家已申请退款并自动通过，订单已取消';
            }
            return '商家超时未处理，已自动退款';
        }

        if ($operatorType == 'admin') {
            return '平台已介入，已退款';
        }

        return '商家已完成退款，售后完成';
    }

    //商家退款
    public function handleSellerWalletRefund($shop_id, $order_id, $after_sale_id)
    {
        $shop_wallet    = Db::name('shop_wallet')->where(['shop_id' => $shop_id])->find();
        $order_purchase = Db::name('order_purchase')->where(['shop_id' => $shop_id, 'order_id' => $order_id])->find();
        $order_goods    = $this->getOneOrderGoods($order_id);
        $order          = Db::name('order')->where('id', $order_id)->find();
        $after_sale     = Db::name('order_after_sale')->where('id', $after_sale_id)->find();
        $use_stock_num  = $order_purchase['use_stock_num'];
        $goods_quantity = $after_sale['goods_quantity'];//退款数量


        $shipping_fee = $order['purchase_freight'] / $order_goods['goods_num'];
        $price        = $order_purchase['price'];


        $shipping_fee_amount = 0;
        $amount              = 0;//商家退款金额


        if ($after_sale['is_refund_fee'] == 1) {
            $shipping_fee_amount = $shipping_fee * $goods_quantity;
        }


        //减去囤货的数量
        if ($goods_quantity < $use_stock_num) {
            $use_stock_num  = $goods_quantity;
            $goods_quantity = 0;
        } else {
            $goods_quantity -= $use_stock_num;
        }


        $amount = $price * $goods_quantity + $shipping_fee_amount;
        $amount = round($amount, 2);


        //进行库存退款
        if ($use_stock_num > 0) {
            GoodsDiscountService::incShopStockFromPurchase($order_purchase['id'], $use_stock_num);
        }

        if ($amount > 0) {
            if ($order_purchase['zf_type'] == 1) {
                Db::name('shop_detail')->insert([
                    'time'         => time(),
                    'de_type'      => 1,
                    'sr_type'      => 3,
                    'price'        => $amount,
                    'table'        => 'order_after_sale',
                    'table_id'     => $after_sale_id,
                    'shop_id'      => $shop_id,
                    'wat_id'       => $shop_wallet['id'],
                    'before_price' => $shop_wallet['total_balance'],
                    'now_price'    => $shop_wallet['total_balance'] + $amount,
                    'source'       => '售后退款',
                ]);
                Db::name('shop_wallet')->where(['id' => $shop_wallet['id']])->setInc('total_balance', $amount);
                Db::name('shop_wallet')->where(['id' => $shop_wallet['id']])->setInc('balance', $amount);
            } else if ($order_purchase['zf_type'] == 2 || $order_purchase['zf_type'] == 3) {
                //将订单采购金额退还到采购平台账户余额
                $userInfo = Db::name('user')->where(['shop_id' => $shop_id])->find();
                Db::name('user_balance')->insert([
                    'uid'         => $userInfo['id'],
                    'amount'      => $amount,
                    'old_balance' => $userInfo['balance'],
                    'new_balance' => $userInfo['balance'] + $amount,
                    'status'      => 1,
                    'type'        => 2,
                    'table'       => 'order_after_sale',
                    'table_id'    => $after_sale_id,
                    'create_time' => time(),

                ]);
                Db::name('user')->where(['id' => $userInfo['id']])->setInc('balance', $amount);
            }


            $member_id = Db::name('member')->where('shop_id', $shop_id)->value('id');
            //添加平台资金记录
            SupplierAmountService::storeAmountLog(-$amount, '售后退款', $member_id, 'refund');
        }
    }

    public function getSellerRefundAmount($shop_id, $order_id, $after_sale_id, $goods_quantity = 0, $is_refund_fee = false)
    {
        $order_purchase = Db::name('order_purchase')->where(['shop_id' => $shop_id, 'order_id' => $order_id])->find();
        $order_goods    = $this->getOneOrderGoods($order_id);
        $after_sale     = Db::name('order_after_sale')->where('id', $after_sale_id)->find();
        $use_stock_num  = $order_purchase['use_stock_num'];
        $order          = Db::name('order')->where('id', $order_id)->find();
        if ($goods_quantity == 0) {
            $goods_quantity = $after_sale['goods_quantity'];//退款数量
        }
        if ($is_refund_fee == false) {
            $is_refund_fee = $after_sale['is_refund_fee'];
        }

        $shipping_fee = $order['purchase_freight'] / $order_goods['goods_num'];
        $price        = $order_purchase['price'];


        $shipping_fee_amount = 0;
        $amount              = 0;//商家退款金额


        if ($is_refund_fee == 1) {
            $shipping_fee_amount = $shipping_fee * $goods_quantity;
        }

        //减去囤货的数量
        if ($goods_quantity < $use_stock_num) {
            $goods_quantity = 0;
        } else {
            $goods_quantity -= $use_stock_num;
        }


        $amount = $price * $goods_quantity + $shipping_fee_amount;
        $amount = round($amount, 2);
        return $amount;
    }

    //获取售后单的库存日志
    public function getAfterSaleShopStockLog($purchase_id, $goods_quantity)
    {
        $stock_log = Db::name('shop_stock_log')
            ->where('purchase_id', $purchase_id)
            ->order('id asc')
            ->select();
        $total_num = $goods_quantity;
        $new_log   = [];
        foreach ($stock_log as &$item) {
            if ($total_num <= 0) {
                break;
            }
            $item['num'] = abs($item['num']);
            $item['sku'] = Db::name('goods_option')->where('id', $item['option_id'])->value('title');
            if ($item['sku'] == null) {
                $item['sku'] = lang('默认');
            }
            if ($item['num'] >= $total_num) {
                $item['num'] = $total_num;
                $total_num   = 0;
            } else {
                $total_num -= $item['num'];
            }
            $shop_stock         = Db::name('shop_stock')->where('id', $item['stock_id'])->find();
            $item['goods_name'] = Db::name('goods')->where('id', $shop_stock['goods_id'])->value('goods_name');
            $new_log[]          = $item;
        }
        return $new_log;
    }

    /**
     * cod售后退款扣掉商家余额
     *
     * @param $shop_id
     * @param $after_sale_id
     * @return void
     */
    public function decAmountForCODReturn($shop_id, $after_sale_id)
    {
        $after_sale = Db::name('order_after_sale')->where('id', $after_sale_id)->find();

        $refund_amount = $after_sale['refund_amount'];
        $shop_wallet   = Db::name('shop_wallet')->where(['shop_id' => $shop_id])->find();

        $deduct            = min($refund_amount, $shop_wallet['total_balance']);
        $shopWalletService = new ShopWalletService();
        $shopWalletService->decBalance($deduct, $shop_id, 'order_after_sale', $after_sale_id);


        //如果商家钱包余额不足，则扣除商家保证金
        if ($refund_amount > $shop_wallet['total_balance']) {
            $amount = ShopService::decShopDepositToWallet($shop_id, $refund_amount - $shop_wallet['total_balance']);
            if ($amount > 0) {
                $shopWalletService->decBalance($amount, $shop_id, 'order_after_sale', $after_sale_id);
            }
        }
    }

    public function sendAfterSaleAppNotice($afterSale, $status)
    {
        switch ($status) {
            case AfterSaleService::STATUS_PENDING:
                //申请售后app推送
                NotificationService::sendAppNotificationByUserId([
                    'user_id' => $afterSale['user_id'],
                    'title'   => 'Yêu cầu dịch vụ sau bán hàng đã được gửi',
                    'body'    => 'Yêu cầu dịch vụ sau bán hàng của bạn đã được gửi thành công. Người bán sẽ xử lý càng sớm càng tốt, vui lòng chờ đợi. Bạn có thể kiểm tra tiến độ mới nhất trong chi tiết đơn hàng.',
                ]);
                break;

            case AfterSaleService::STATUS_APPROVED:
                //售后已处理，等待商品寄回app推送
                NotificationService::sendAppNotificationByUserId([
                    'user_id' => $afterSale['user_id'],
                    'title'   => 'Vui lòng gửi lại sản phẩm',
                    'body'    => 'Người bán đã xử lý yêu cầu dịch vụ sau bán hàng của bạn, vui lòng gửi lại sản phẩm!',
                ]);
                break;
            case AfterSaleService::STATUS_COMPLETED:
                $order      = Db::name('order')->where('id', $afterSale['order_id'])->find();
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
                    'event'          => 'refund',
                    'currency'       => 'VND',
                    'transaction_id' => $order['ordernumber'],
                    'value'          => (string)$afterSale['refund_amount'],
                    'items'          => json_encode($items, JSON_UNESCAPED_UNICODE),
                ];

                if ($afterSale['is_update'] == true) {
                    //售后完成app推送
                    NotificationService::sendAppNotificationByUserId([
                        'user_id' => $afterSale['user_id'],
                        'title'   => 'Dịch vụ sau bán hàng đã hoàn tất',
                        'body'    => 'Người bán đã hoàn trả một phần tiền, và khoản hoàn tiền đã được chuyển thành công vào tài khoản của bạn.',
                    ], $data);
                } else {
                    //售后完成app推送
                    NotificationService::sendAppNotificationByUserId([
                        'user_id' => $afterSale['user_id'],
                        'title'   => 'Dịch vụ sau bán hàng đã hoàn tất',
                        'body'    => 'Người bán đã hoàn trả toàn bộ số tiền, và khoản hoàn tiền đã được chuyển thành công vào tài khoản của bạn.',
                    ], $data);
                }
                break;
            case AfterSaleService::STATUS_REJECTED:
                //售后拒绝app推送
                NotificationService::sendAppNotificationByUserId([
                    'user_id' => $afterSale['user_id'],
                    'title'   => 'Dịch vụ sau bán hàng đã hoàn tất',
                    'body'    => 'Người bán đã từ chối hoàn tiền. Bạn vẫn có thể liên hệ với nền tảng để khiếu nại.',
                ]);
                break;
        }
    }

    public function sendAfterSaleAppNoticeToSeller($afterSale, $status)
    {
        $user_id = Db::name('member')->where('shop_id', $afterSale['shop_id'])->value('id');
        switch ($status) {
            case AfterSaleService::STATUS_PENDING:
                //售后待处理app推送
                NotificationService::sendAppNotificationToSellerByUserId([
                    'user_id' => $user_id,
                    'title'   => 'Dịch vụ sau bán hàng chờ xử lý',
                    'body'    => 'Người mua đã gửi yêu cầu dịch vụ sau bán hàng, vui lòng kiểm tra và xử lý càng sớm càng tốt.',
                ]);
                break;

            case AfterSaleService::STATUS_SHIPPED:
                //售后买家已寄回app推送
                NotificationService::sendAppNotificationToSellerByUserId([
                    'user_id' => $user_id,
                    'title'   => 'Người mua đã gửi lại sản phẩm',
                    'body'    => 'Người mua đã gửi lại hàng hóa, vui lòng theo dõi và xác nhận đã nhận hàng kịp thời!',
                ]);
                break;
            case AfterSaleService::STATUS_COMPLETED:
                if ($afterSale['is_update'] == true) {
                    //售后完成app推送
                    NotificationService::sendAppNotificationToSellerByUserId([
                        'user_id' => $user_id,
                        'title'   => 'Dịch vụ sau bán hàng đã hoàn tất',
                        'body'    => 'Đã hoàn trả một phần tiền, khoản hoàn tiền đã được xử lý thành công!',
                    ]);
                } else {
                    //售后完成app推送
                    NotificationService::sendAppNotificationToSellerByUserId([
                        'user_id' => $user_id,
                        'title'   => 'Dịch vụ sau bán hàng đã hoàn tất',
                        'body'    => 'Đã hoàn trả toàn bộ số tiền, khoản hoàn tiền đã được xử lý thành công!',
                    ]);
                }
                break;
            case AfterSaleService::STATUS_REJECTED:
                //售后拒绝app推送
                NotificationService::sendAppNotificationToSellerByUserId([
                    'user_id' => $user_id,
                    'title'   => 'Dịch vụ sau bán hàng đã hoàn tất',
                    'body'    => 'Yêu cầu hoàn tiền đã bị từ chối, dịch vụ sau bán hàng đã hoàn tất!',
                ]);
                break;
        }
    }
}
