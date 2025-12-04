<?php

namespace app\shopapi\controller;

use app\api\model\Goods as GoodsModel;
use app\api\model\GoodsOption;
use app\Service\GoodsDiscountService;
use app\Service\LockService;
use app\Service\Notification\NotificationService;
use app\Service\OrderService;
use app\Service\PayForGPayService;
use app\Service\ShopService;
use think\Db;
use think\Log;

class PurchaseOrder extends Common
{

    //采购订单列表
    public function get_list()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $size = input('param.size') ? input('param.size') : 10;
        if (!is_numeric($size)) {
            datamsg(400, '长度类型错误');
        }

        $filter = input('post.filter');
        if (!$filter || !in_array($filter, [1, 2, 3, 4, 5, 6])) {
            $filter = 1;
        }
        $where = [];

        switch ($filter) {
            //全部
            case 1:
                $sort = ['a.addtime' => 'desc', 'a.id' => 'desc'];
                break;
            //待付款
            case 2:
                $where = ['a.state' => 0, 'a.fh_status' => 0, 'a.order_status' => 0];
                $sort  = ['a.addtime' => 'desc', 'a.id' => 'desc'];
                break;
            //待发货
            case 3:
                $where = ['a.state' => 1, 'a.fh_status' => 0, 'a.order_status' => 0];
                $sort  = ['a.pay_time' => 'desc', 'a.id' => 'desc'];
                break;
            //待收货
            case 4:
                $where = ['a.state' => 1, 'a.fh_status' => 1, 'a.order_status' => 0];
                $sort  = ['a.fh_time' => 'desc', 'a.id' => 'desc'];
                break;
            //待评价
            case 5:
                $where = ['a.state' => 1, 'a.fh_status' => 1, 'a.order_status' => 1, 'a.ping' => 0];
                $sort  = ['a.coll_time' => 'desc', 'a.id' => 'desc'];
                break;
            //已取消
            case 6:
                $where = ['a.order_status' => 3];
                $sort  = ['a.can_time' => 'desc', 'a.id' => 'desc'];
                break;
        }

        if (input('post.search')) {
            $where['a.ordernumber|b.goods_name'] = ['like', '%' . input('post.search') . '%'];
        }
        $orderService = new OrderService();
        $data = Db::name('order')->alias('a')
            ->join('order_goods b', 'b.order_id = a.id')
            ->field('a.id,a.ordernumber,a.total_price,a.state,a.fh_status,a.order_status,a.ping,a.send_out,b.goods_attr_id,
            b.goods_name,b.thumb_url,b.goods_attr_str,b.goods_num,b.price,b.goods_id,b.goods_attr_id,b.goods_num,a.purchase_freight')
            ->where(['a.shop_id' => $shopId, 'a.is_show' => 1, 'a.shouhou' => 0, 'a.supplier_id' => 0])
            ->where($where)
            ->order($sort ?? null)
            ->paginate($size)
            ->each(function ($v)use($orderService) {

                //商品信息
                $goods = Db::name('goods')->where('id', $v['goods_id'])->find();
                //平台售价
                $price = $goods['shop_price'];
                if ($goods['hasoption'] == 1) {
                    //多规格售价
                    $option = (new GoodsOption())->getGoodsOption($v['goods_id'], $v['goods_attr_id']);
                    $price = $option['shop_price'];
                }
                $sell_pay_price = $price * $v['goods_num'] + $v['purchase_freight'];

                //订单状态
                if ($v['state'] == 0 && $v['fh_status'] == 0 && $v['order_status'] == 0) {
                    $v['order_zt'] = "待付款";
                    $v['filter']   = 2;
                } elseif ($v['state'] == 1 && $v['fh_status'] == 0 && $v['order_status'] == 0) {
                    $v['order_zt']     = "待发货";
                    $v['filter']       = 3;
                    $v['shop_payment'] = 0;//商家是否已付款,申请发货
                    $v['send_time']    = 0;//平台最晚发货时间
                    //待发货查看卖家是否已向平台申请发货
                    $stock = Db::name('order_purchase')->where('order_id', $v['id'])->find();
                    if ($stock) {
                        $v['shop_payment'] = 1;
                        $v['send_time']    = $stock['send_time'];
                    }
                } elseif ($v['state'] == 1 && $v['fh_status'] == 1 && $v['order_status'] == 0) {
                    $v['order_zt'] = "待收货";
                    $v['filter']   = 4;
                } elseif ($v['state'] == 1 && $v['fh_status'] == 1 && $v['order_status'] == 1 && $v['ping'] == 0) {
                    $v['order_zt'] = "待评价";
                    $v['filter']   = 5;
                } elseif ($v['order_status'] == 3) {
                    $v['order_zt'] = "已取消";
                    $v['filter']   = 6;
                }
                if ($v['send_out'] < time()) {
                    $v['is_send_out'] = 1;
                }
                $v['isSelected'] = false;
                $v['sell_pay_price'] = $sell_pay_price;

                $v = $orderService->thumbUrlRow($v);

                return $v;
            });
        datamsg(200, '获取订单信息成功', set_lang($data));
    }

    //采购订单详情
    public function details()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        if (!input('post.order_num')) {
            datamsg(400, '缺少订单号', array('status' => 400));
        }
        $order_num = input('post.order_num');

        $info = Db::name('order')->alias('a')
            ->field('a.*,b.order_number as order_zong_number')
            ->join('sp_order_zong b', 'a.zong_id = b.id', 'LEFT')
            ->where(['a.ordernumber' => $order_num, 'a.shop_id' => $shopId, 'a.is_show' => 1])
            ->find();
        if (!$info) {
            datamsg(400, '找不到相关订单', array('status' => 400));
        }
        $OrderService = new OrderService();
        // 处理 coupon_str
        if ($info['coupon_str'] !== '' || $info['coupon_str'] !== null) {
//            $info['coupon_str'] = str_replace(['满', '减'], [lang('满'), lang('减')], $info['coupon_str']);
            $info['coupon_str'] = $OrderService->couponStr($info['coupon_str']);
        }

        //订单状态
        if ($info['state'] == 0 && $info['fh_status'] == 0 && $info['order_status'] == 0) {
            $info['order_zt'] = "待付款";
            $info['filter']   = 2;
        } elseif ($info['state'] == 1 && $info['fh_status'] == 0 && $info['order_status'] == 0) {
            $info['order_zt']     = "待发货";
            $info['filter']       = 3;
            $info['shop_payment'] = 0;//商家是否已付款,申请发货
            $info['send_time']    = 0;//平台最晚发货时间
            //待发货查看卖家是否已向平台申请发货
            $stock = Db::name('order_purchase')->where('order_id', $info['id'])->find();
            if ($stock) {
                $info['shop_payment'] = 1;
                $info['send_time']    = $stock['send_time'];
            }
        } elseif ($info['state'] == 1 && $info['fh_status'] == 1 && $info['order_status'] == 0) {
            $info['order_zt'] = "待收货";
            $info['filter']   = 4;
        } elseif ($info['state'] == 1 && $info['fh_status'] == 1 && $info['order_status'] == 1 && $info['ping'] == 0) {
            $info['order_zt'] = "待评价";
            $info['filter']   = 5;
        } elseif ($info['order_status'] == 3) {
            $info['order_zt'] = "已取消";
            $info['filter']   = 6;
        }
        $info['is_send_out'] = 0;
        if ($info['send_out'] < time()) {
            $info['is_send_out'] = 1;
        }

        //商品信息
        $info['goodsinfo'] = Db::name('order_goods')
            ->where('order_id', $info['id'])
            ->field('id,goods_id,goods_name,thumb_url,goods_attr_str,price,goods_num,th_status,goods_attr_id')
            ->find();

        //物流
        if ($info['fh_status'] == 1) {
            $order_wulius    = Db::name('order_wuliu')->where('order_id', $info['id'])->find();
            $info['ps_name'] = $order_wulius['ps_name'];
            $info['ps_num']  = $order_wulius['ps_num'];
        }
        $orderService = new OrderService();
        $info['goodsinfo'] = $orderService->thumbUrlRow($info['goodsinfo']);


        $info['contacts'] = substr($info['contacts'], 0, 1) . '***' . substr($info['contacts'], -1);
        $info['telephone'] = substr($info['telephone'], 0, 1) . '******' . substr($info['telephone'], -1);
        $info['area'] = '********';
        datamsg(200, '获取订单详情成功', set_lang($info));
    }

    //采购订单申请发货
    public function send()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        if ((string)input('post.order_num') === '') {
            datamsg(400, '缺少订单号', array('status' => 400));
        }

        $order_num = (string)input('post.order_num');

        $order_info = Db::name('order')->alias('a')
            ->join('order_goods b', 'b.order_id = a.id')
            ->field('a.id,a.user_id,b.goods_id,a.freight,b.goods_num,b.goods_attr_id,a.purchase_freight')
            ->where(['a.ordernumber'  => $order_num, 'a.shop_id' => $shopId, 'a.state' => 1, 'a.fh_status' => 0,
                     'a.order_status' => 0, 'a.shouhou' => 0,
            ])
            ->find();
        if ($order_info === null) {
            datamsg(400, '找不到相关订单', array('status' => 400));
        }

        $order_purchase = Db::name('order_purchase')
            ->where('order_id', (int)$order_info['id'])
            ->find();
        if ($order_purchase != null){
            datamsg(200, '创建订单成功', [
                'order_number' => $order_purchase['order_number'],
                'total_price'  => $order_purchase['total_price']
            ]);
        }

        // 商品信息
        $goods_info = Db::name('goods')
            ->where('id', $order_info['goods_id'])
            ->find();


        $option_id = 0;
        // 平台售价
        $price = $goods_info['shop_price'];
        if ((int)$goods_info['hasoption'] === 1) {
            //多规格售价
            // $price = Db::name('goods_option')->where('specs', $order_info['goods_attr_id'])->value('shop_price');
            $option = (new GoodsOption())->getGoodsOption($order_info['goods_id'], $order_info['goods_attr_id']);
            $price  = $option['shop_price'];
            $option_id = $option['id'];
            unset($option);
        }
        /**
         * 囤货库存判断
         */
        $quantity = $order_info['goods_num'];
        $number = 0;//抵扣数量
        $shop_stock = Db::name('shop_stock')->where('goods_id', $order_info['goods_id'])->where('shop_id', $shopId)->where('option_id', $option_id)->sum('stock');
        if ($shop_stock > 0){
            if ($quantity > $shop_stock){
                $number = $shop_stock;
            }else{
                $number = $quantity;
            }
            $quantity -= $number;
        }

        $price +=  GoodsModel::tax_price((float)$price, (float)$goods_info['tax_rate']);
        $total_price = $price * $quantity + $order_info['purchase_freight'];

        $orderNumber = 'DP' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
        $data        = [
            'order_number' => $orderNumber,
            'shop_id'      => $shopId,
            'order_id'     => $order_info['id'],
            'total_price'  => $total_price,
            'addtime'      => time(),
            'use_stock_num' => $number,
            'stock_amount' => $number * $price,
            'price' => $price,
        ];

        // 启动事务
        Db::startTrans();
        try {
            $order_id = Db::name('order_purchase')->insertGetId($data);
            //减去囤货库存
            if ($number > 0) {
                $shop_stock = Db::name('shop_stock')->where('stock', '>', 0)->where('goods_id', $order_info['goods_id'])->where('shop_id', $shopId)->where('option_id', $option_id)->order('id asc')->select();
                foreach ($shop_stock as $item) {
                    if ($item['stock'] >= $number) {
                        GoodsDiscountService::decShopStock($item['id'], $option_id, $number, $order_id);
                        break;
                    } else {
                        $number -= $item['stock'];
                        GoodsDiscountService::decShopStock($item['id'], $option_id, $item['stock'], $order_id);
                    }
                }
            }
        } catch (\Exception $e) {
            // 回滚事务
            Log::info('手机发货失败：' . $e->getTraceAsString());
            Db::rollback();
            datamsg(400, '创建订单失败', [
                'order_number' => $orderNumber,
                'total_price'  => $data['total_price']
            ]);
        }
        //商家发货app推送
        NotificationService::sendAppNotificationByUserId([
            'user_id' => $order_info['user_id'],
            'title' => 'Đơn hàng của bạn đã được giao đi',
            'body' => 'Người bán đã gửi hàng, đơn hàng đang được vận chuyển. Vui lòng chờ đợi, bạn có thể kiểm tra thông tin vận chuyển trong chi tiết đơn hàng.'
        ]);
        datamsg(200, '创建订单成功', [
            'order_number' => $orderNumber,
            'total_price'  => $data['total_price']
        ]);
    }

    public function sendList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        $lock_key = 'purchase:' . $shopId;
        LockService::checkLock($lock_key, 6);
        if ((string)input('post.id') === '') {
            datamsg(400, '缺少订单号', array('status' => 400));
        }
        $paypwd = input('post.paypwd');//支付密码
        $type = input('post.type');//支付类型

        if ($type == 3) {
            return $this->sendListOnline($shopId);
        }

        if ($type == 1) {//商家余额支付
            $shop_info = Db::name('shop_admin')->where('shop_id', $shopId)->find();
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
        }else{// 商家发货不能用在线支付
            datamsg(400, '请选择支付方式');
        }
        $order_config = Db::name('order_timeout')->where('id',1)->find();
        //平台最晚发货时间
        $send_time = empty($order_config['purchase_send_timeout']) ? 72 : $order_config['purchase_send_timeout'];
        $send_time = $send_time * 3600;

        //自动确认收货时间
        $zdsh_time = empty($order_config['order_confirm']) ? 10 : $order_config['order_confirm'];
        $zdsh_time = $zdsh_time * 86400;

        if ($type == 1) {
            $shop_wallet = Db::name('shop_wallet')->where('shop_id', $shopId)->find();
            if (empty($shop_wallet)) {
                datamsg(400, '余额不足');
            }
        } elseif($type == 2) {
            $user_wallet_data = Db::name('user')->where('shop_id', $shopId)->find();
            if (empty($user_wallet_data)) {
                datamsg(400, '采购平台余额不足');
            }
        }
        $orderIdArr = explode(",", input('post.id'));
        if(empty($orderIdArr)){
            datamsg(400, '请选择订单');
        }

        if(count($orderIdArr)>25){
            datamsg(400, '一次最多可以处理25个订单');
        }

        $totalPrice = 0;
        $success=0;
        $fail=0;
        foreach ($orderIdArr as $key=>$orderId) {
            $order_info = Db::name('order')->alias('a')
                ->join('order_goods b', 'b.order_id = a.id')
                ->field('a.id,a.zf_type,a.total_price,a.shouhou,a.invite_profit_amount,a.purchase_freight,b.goods_id,a.freight,b.goods_num,b.goods_attr_id,a.ordernumber,a.user_id')
                ->where(['a.id' => $orderId, 'a.shop_id' => $shopId, 'a.state' => 1, 'a.fh_status' => 0,
                    'a.order_status' => 0, 'a.shouhou' => 0,
                ])->find();
            if ($order_info === null) {
                $fail++;
                Log::info('批量提货店铺数据不存在'.$orderId);
                continue;
            }
            $orderPurchase = Db::name('order_purchase')
                ->where('order_id', (int)$order_info['id'])
                ->find();
            if($orderPurchase!=null){
                Log::info('数据重复错误'.$order_info['id']);
                $fail++;
                continue;
            }


            $price       = 0;
            $order_goods = Db::name('order_goods')->where('order_id', $order_info['id'])->select();
            foreach ($order_goods as &$item) {
                $stock_key = $item['goods_id'] .'_'. $item['goods_attr_id'];
                if (!isset($stock[$stock_key])){
                    $stock[$stock_key] = ShopService::getShopStock($item['shop_id'], $item['goods_id'], $item['goods_attr_id']);
                }


                $item['price']     = ShopService::getOrderPurchasePrice($item['goods_id'], $item['goods_attr_id']);
                $item['use_stock'] = min($item['goods_num'], $stock[$stock_key]);
                $item['goods_num'] -= $item['use_stock'];
                $item['amount']    = $item['goods_num'] * $item['price'];
//                    $item['to_stock_up']  = ShopService::canToStockUp($item['goods_num'], $item['shop_id'], $item['goods_id'], $item['goods_attr_id']);
                $item['stock_amount'] = $item['use_stock'] * $item['price'];
                $price                = $item['price'];

                $stock[$stock_key] -= $item['use_stock'];
            }
            $use_stock    = array_sum(array_column($order_goods, 'use_stock'));//囤货抵扣
            $stock_amount = array_sum(array_column($order_goods, 'stock_amount'));//抵扣金额
            $total_price  = array_sum(array_column($order_goods, 'amount')) + $order_info['purchase_freight'];

            if ($type == 1) {
                $shop_wallet = Db::name('shop_wallet')->where('shop_id', $shopId)->find();
                if ($shop_wallet['total_balance'] < $total_price) {
                    $fail++;
                    Log::info('商家余额不足'.$order_info['id']);
                    if($key==0){
                        datamsg(401, '商家余额不足');
                        exit();
                    }
                    break;
                }
            } elseif ($type == 2) {
                $user_wallet_data = Db::name('user')->where('shop_id', $shopId)->find();
                if ($user_wallet_data['balance'] < $total_price) {
                    $fail++;
                    Log::info('进货平台余额不足'.$order_info['id']);
                    if($key==0) {
                        datamsg(401, '进货平台余额不足');
                        exit();
                    }
                    break;
                }
            }



            // 启动事务
            Db::startTrans();

            $orderNumber = 'DP' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
            try {
                $data = [
                    'order_number' => $orderNumber,
                    'shop_id' => $shopId,
                    'order_id' => $order_info['id'],
                    'total_price' => $total_price,
                    'addtime' => time(),
                    'price' => $price,
                    'stock_amount'  => $stock_amount,
                    'use_stock_num' => $use_stock,
//                    'state' => 1,
//                    'zf_type' => $type,
//                    'pay_time' => time(),
//                    'send_time' => time() + $send_time,
                ];

                // 创建采购订单
                $order_purchase_id = Db::name('order_purchase')->insertGetId($data);

                if ($type == 1) {
                    //减少商家余额
                    Db::name('shop_wallet')->where('shop_id', $shopId)->setDec('total_balance', $data['total_price']);
                    //优先扣除余额,余额不够扣除佣金
                    if ($shop_wallet['balance'] >= $data['total_price']) {
                        Db::name('shop_wallet')->where('shop_id', $shopId)->setDec('balance', $data['total_price']);
                    } else {
                        $deduct = $data['total_price'] - $shop_wallet['balance'];
                        Db::name('shop_wallet')->where('shop_id', $shopId)->update(['balance' => 0]);
                        Db::name('shop_wallet')->where('shop_id', $shopId)->setDec('commission', $deduct);
                    }
                    //添加商家余额变更记录
                    Db::name('shop_detail')->insert([
                        'de_type' => 2,
                        'zc_type' => 2,
                        'price' => $data['total_price'],
                        'table' => 'order_purchase',
                        'table_id' => $order_purchase_id,
                        'shop_id' => $shopId,
                        'wat_id' => $shop_wallet['id'],
                        'before_price' => $shop_wallet['total_balance'],
                        'now_price' => $shop_wallet['total_balance'] - $data['total_price'],
                        'time' => time(),
                    ]);
                } elseif ($type == 2) {
                    //添加采购平台余额变更记录
                    Db::name('user_balance')->insert([
                        'uid' => $user_wallet_data['id'],
                        'amount' => $data['total_price'],
                        'old_balance' => $user_wallet_data['balance'],
                        'new_balance' => $user_wallet_data['balance'] - $data['total_price'],
                        'status' => 2,
                        'type' => 7,
                        'table' => 'order_purchase',
                        'table_id' => $order_purchase_id,
                        'create_time' => time(),
                    ]);
                    //更新采购平台余额
                    Db::name('user')->where('shop_id', $shopId)->update(['balance' => $user_wallet_data['balance'] - $data['total_price']]);
                }

                $settle_amount = OrderService::getSettleAmount($order_info);

                Db::name('order_purchase')->where('id',$order_purchase_id)->update([
                    'state'=>1,
                    'zf_type'=>$type,
                    'pay_time'=>time(),
                    'send_time'=>time() + $send_time,
                ]);
                Db::name('order')->where('id', $data['order_id'])->update([
                    'fh_status' => 1,
                    'fh_time' => time(),
                    'is_fine' => empty($fine) ? 0 : 1,
                    'fine' => empty($fine) ? 0 : $fine,
                    'zdsh_time' => time() + $zdsh_time,
                    'settle_amount' => $settle_amount,
                ]);

                // 提交事务
                Db::commit();
                $success++;
                //减去囤货库存
                if ($use_stock > 0) {
                    foreach ($order_goods as $value) {
                        GoodsDiscountService::decShopStock($shopId, $value['goods_id'], $value['goods_attr_id'], $value['use_stock'], $order_purchase_id);
                    }
                }

                //商家发货app推送
                NotificationService::sendAppNotificationByUserId([
                    'user_id' => $order_info['user_id'],
                    'title' => 'Đơn hàng của bạn đã được giao đi',
                    'body' => 'Người bán đã gửi hàng, đơn hàng đang được vận chuyển. Vui lòng chờ đợi, bạn có thể kiểm tra thông tin vận chuyển trong chi tiết đơn hàng.'
                ]);
            } catch (\Exception $e) {
                $fail++;
                // 回滚事务
                Log::info('手机批量发货失败：'.$e->getTraceAsString());
                Db::rollback();
            }
        }
        if ($success > 0) {
            if ($fail > 0) {
                datamsg(400, '由于金额不足,部分订单处理失败请刷新查看');
            } else {
                datamsg(200, '成功');
            }
        } else {
            datamsg(400, '失败');
        }
    }

    public function sendListOnline($shopId){

        $order_config = Db::name('order_timeout')->where('id', 1)->find();
        //平台最晚发货时间
        $send_time = empty($order_config['purchase_send_timeout']) ? 72 : $order_config['purchase_send_timeout'];
        $send_time = $send_time * 3600;

        //自动确认收货时间
        $zdsh_time = empty($order_config['order_confirm']) ? 10 : $order_config['order_confirm'];
        $zdsh_time = $zdsh_time * 86400;

        $orderIdArr = explode(",", input('post.id'));
        if (empty($orderIdArr)) {
            datamsg(400, '请选择订单');
        }

        if (count($orderIdArr) > 25) {
            datamsg(400, '一次最多可以处理25个订单');
        }

        $totalPrice = 0;
        $success = 0;
        $fail = 0;
        $purchase_ids = [];
        $total_amount = 0;//订单总价
        $url = "";
        try {
            // 启动事务
            Db::startTrans();
            $error="";
            foreach ($orderIdArr as $key => $orderId) {
                $order_info = Db::name('order')->alias('a')
                    ->join('order_goods b', 'b.order_id = a.id')
                    ->field('a.id,a.zf_type,a.total_price,a.shouhou,a.invite_profit_amount,a.purchase_freight,b.goods_id,a.freight,b.goods_num,b.goods_attr_id,a.ordernumber,a.user_id')
                    ->where(['a.id' => $orderId, 'a.shop_id' => $shopId, 'a.state' => 1, 'a.fh_status' => 0,
                        'a.order_status' => 0, 'a.shouhou' => 0,
                    ])->find();

                if ($order_info === null) {
                    $fail++;
                    Log::info('批量提货店铺数据不存在' . $orderId);
                    $error='批量提货店铺数据不存在';
                    continue;
                }

//                if ($orderPurchase != null) {
//                    Log::info('数据重复错误' . $order_info['id']);
//                    $error='批量提货数据重复错误';
//                    $fail++;
//                    continue;
//                }
                $price = 0;
                $order_goods = Db::name('order_goods')->where('order_id', $order_info['id'])->select();

                foreach ($order_goods as &$item) {
                    $stock_key = $item['goods_id'] . '_' . $item['goods_attr_id'];
                    if (!isset($stock[$stock_key])) {
                        $stock[$stock_key] = ShopService::getShopStock($item['shop_id'], $item['goods_id'], $item['goods_attr_id']);
                    }
                    $item['price'] = ShopService::getOrderPurchasePrice($item['goods_id'], $item['goods_attr_id']);
                    $item['use_stock'] = min($item['goods_num'], $stock[$stock_key]);
                    $item['goods_num'] -= $item['use_stock'];
                    $item['amount'] = $item['goods_num'] * $item['price'];
                    $item['stock_amount'] = $item['use_stock'] * $item['price'];
                    $price = $item['price'];
                    $stock[$stock_key] -= $item['use_stock'];
                }
                $use_stock = array_sum(array_column($order_goods, 'use_stock'));//囤货抵扣
                $stock_amount = array_sum(array_column($order_goods, 'stock_amount'));//抵扣金额
                $total_price = array_sum(array_column($order_goods, 'amount')) + $order_info['purchase_freight'];

                $orderNumber = 'DP' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
                $total_amount += $total_price;
                $data = [
                    'order_number' => $orderNumber,
                    'shop_id' => $shopId,
                    'order_id' => $order_info['id'],
                    'total_price' => $total_price,
                    'addtime' => time(),
                    'price' => $price,
                    'stock_amount' => $stock_amount,
                    'use_stock_num' => $use_stock,
                ];
                // 创建采购订单
                $orderPurchase = Db::name('order_purchase')
                    ->where('order_id', (int)$order_info['id'])
                    ->find();
                if($orderPurchase==null){
                    $order_purchase_id = Db::name('order_purchase')->insertGetId($data);

                }else{
                    $order_purchase_id=$orderPurchase['id'];
                }
                $purchase_ids[] = $order_purchase_id;
                // 提交事务
                $success++;
            }

            if($success==0){
                Db::rollback();
                datamsg(400, '失败原因'.$error);
            }

            $order_set_id = Db::name('order_purchase_set')->insertGetId([
                'total_amount' => $total_amount,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            Db::name('order_purchase')->whereIn('id', $purchase_ids)->update([
                'order_set_id' => $order_set_id,
            ]);

            if ($total_amount > 0) {
                $payService = new PayForGPayService();
                $url = $payService->pay([
                    'order_id'   => $order_set_id,
                    'user_id'    => $shopId,
                    'amount'     => $total_amount,
                    'back_url'   => 'https://' . $_SERVER['HTTP_HOST'] . '/shop/order/lst',
                    'order_type' => 'order_purchase',
                ]);
            }else{
                Db::rollback();
                datamsg(400, '线上支付金额不能是0');
            }
            Db::commit();
            datamsg(200, '成功', ['url' => $url]);
        } catch (\Exception $e) {
            // 回滚事务
            Log::info('手机批量发货失败：' . $e->getTraceAsString());
            Db::rollback();
        }
        datamsg(400, '失败');
    }

}
