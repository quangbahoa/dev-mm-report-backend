<?php

namespace app\shop\controller;

use app\api\model\GoodsOption;
use app\Service\GoodsDiscountService;
use app\Service\LockService;
use app\Service\Notification\NotificationService;
use app\Service\OrderService;
use app\Service\PayForGPayService;
use app\Service\ShopService;
use think\Db;
use think\Log;

class Order extends Common
{

    public function lst()
    {
        $shop_id = session('shopsh_id');

        $filter  = input('filter/d', 10, fn($val) => in_array($val, [1, 2, 3, 4, 5, 6, 10]) ? (int)$val : 10);
        $keyword = input('keyword/s', '', fn($val) => trim($val));
        $start   = input('start/s', '');
        $end     = input('end/s', '');

        $where = [];
        switch ($filter) {
            // 待支付
            case 1:
                $where = ['a.state' => 0, 'a.fh_status' => 0, 'a.order_status' => 0];
                break;
            // 待发货
            case 2:
                $where = ['a.state' => 1, 'a.fh_status' => 0, 'a.order_status' => 0];
                break;
            // 已发货
            case 3:
                $where = ['a.state' => 1, 'a.fh_status' => 1, 'a.order_status' => 0];
                break;
            // 已完成
            case 4:
                $where = ['a.state' => 1, 'a.fh_status' => 1, 'a.order_status' => 1];
                break;
            // 已取消
            case 5:
                $where = ['a.order_status' => 3];
                break;
            // 全部
            case 10:
            default:
                break;
        }

        if ($keyword !== '') {
            $where['a.ordernumber'] = ['like', "%{$keyword}%"];
        }

        if ($start !== '') {
            $where['a.addtime'][] = ['>=', strtotime($start . ' 00:00:00')];
        }

        if ($end !== '') {
            $where['a.addtime'][] = ['<=', strtotime($end . ' 23:59:59')];
        }

        $list = Db::name('order')->alias('a')
            ->field('a.*,b.user_name,b.phone,c.ps_name,c.ps_num')
            ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
            ->join('sp_order_wuliu c', 'a.id = c.order_id', 'LEFT')
            ->where('a.shop_id', $shop_id)
            ->where('a.supplier_id', 0)
            ->where('shouhou', 0)
            ->where($where)
            ->order('a.addtime desc')
            ->paginate(25, false, ['query' => request()->param()])
            ->each(function ($item, $key) use ($shop_id) {
                if ($item['send_out'] > 0 && $item['send_out'] < time() && $item['fh_status'] == 0) {
                    $item['is_send_out'] = 1;
                }
                if ($item['invite_code']) {
                    $invite_member            = Db::name('member')->where(['recode' => $item['invite_code']])->find();
                    $item['invite_user_name'] = $invite_member['user_name'];
                }
                $item['contacts'] = mb_substr($item['contacts'], 0, 1) . '***' . mb_substr($item['contacts'], -1);
                $item['telephone']    = mb_substr($item['telephone'], 0, 1) . '******' . mb_substr($item['telephone'], -1);
                return $item;
            });

        $this->assign('filter', $filter);
        $this->assign('pnum', input('page/d', 1));
        $this->assign('page', $list->render());          // 赋值分页输出
        $this->assign('list', $list);                    // 赋值数据集
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }

    //订单详情
    public function info()
    {
        if (input('order_id')) {
            $shop_id  = session('shopsh_id');
            $order_id = input('order_id');
            $orderService = new OrderService();
            $orders   = Db::name('order')->alias('a')
                ->field('a.*,b.user_name,b.phone,e.order_number')
                ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
                ->join('order_zong e', 'a.zong_id = e.id', 'LEFT')
                ->where('a.id', $order_id)
                ->where('a.shop_id', $shop_id)
                ->find();
            if ($orders) {
                $orders['user_name'] = mb_substr($orders['user_name'], 0, 1) . '***' . mb_substr($orders['user_name'], -1);
                $orders['phone']     = mb_substr($orders['phone'], 0, 1) . '******' . mb_substr($orders['phone'], -1);
                $orders['contacts']  = mb_substr($orders['contacts'], 0, 1) . '***' . mb_substr($orders['contacts'], -1);
                $orders['telephone'] = mb_substr($orders['telephone'], 0, 1) . '******' . mb_substr($orders['telephone'], -1);

                if ($orders['coupon_str'] !== '') {
                    $orders['coupon_str'] = (new OrderService())->couponStr($orders['coupon_str']);
                }

                // 支付方式
                $orders['pay_type_name'] = Db::name('pay_type')->where('id', $orders['zf_type'])->value('pay_name');

                if ($orders['state'] == 0 && $orders['fh_status'] == 0 && $orders['order_status'] == 0) {
                    $orders['zhuangtai'] = 1;
                } elseif ($orders['state'] == 1 && $orders['fh_status'] == 0 && $orders['order_status'] == 0) {
                    $orders['zhuangtai'] = 2;
                } elseif ($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 0) {
                    $orders['zhuangtai'] = 3;
                } elseif ($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 1) {
                    $orders['zhuangtai'] = 4;
                } elseif ($orders['order_status'] == 3) {
                    $orders['zhuangtai'] = 5;
                }

                $order_goodres = Db::name('order_goods')->where('order_id', $orders['id'])->select();
                foreach ($order_goodres as $k => $v) {
                    $order_goodres[$k]['dan_price'] = sprintf("%.2f", $v['price'] * $v['goods_num']);
                    $order_goodres[$k]['thumb_url'] = url_format($order_goodres[$k]['thumb_url']);
                }
                $order_goodres = $orderService->thumbUrl($order_goodres);
                $wulius = Db::name('order_wuliu')->where('order_id', $order_id)->find();

                $order_purchases = Db::name('order_purchase')->where('order_id', $order_id)->find();

                $this->assign('orders', $orders);
                $this->assign('order_goodres', $order_goodres);
                $this->assign('wulius', $wulius);
                $this->assign('order_purchases', $order_purchases);
                return $this->fetch();
            } else {
                $this->error('订单信息错误');
            }
        } else {
            $this->error('缺少订单信息');
        }
    }

    public function buy_send()
    {
        $shop_id  = session('shopsh_id');
        $order_id = input('id');

        // 商家余额
        $shop_balance = Db::name('shop_wallet')->where('shop_id', $shop_id)->value('total_balance');
        // 是否设置商家支付密码
        $has_shop_pay_pwd = (string)Db::name('shop_admin')->where('shop_id', $shop_id)->value('paypwd') !== '';
        //进货平台余额
        // $user_balance = Db::name('user')->where('shop_id', $shop_id)->value('balance');
        ['balance' => $user_balance, 'paypwd' => $user_pay_pwd] = Db::name('user')->where('shop_id', $shop_id)->field(['balance', 'paypwd'])->find();
        $has_user_pay_pwd = (string)$user_pay_pwd !== '';
        unset($user_pay_pwd);


        $total_amount       = 0;//支付金额
        $total_quantity     = 0;//总数量
        $total_use_stock    = 0;//囤货抵扣
        $total_stock_amount = 0;//抵扣金额
        $total_shipping_fee = 0;//运费
        $total_price        = 0;//总价


        //订单信息
        $orders = Db::name('order')
            ->field('id,coupon_id,coupon_str,goods_price,freight,tax_price,youhui_price,total_price,purchase_freight')
            ->where(['state' => 1, 'fh_status' => 0, 'order_status' => 0, 'is_send_out' => 0])
            ->whereIn('id', explode(',', $order_id))
            ->select();

        $stock = [];//库存列表
        $orderService=new OrderService();
        foreach ($orders as &$order) {
            //订单商品信息
            $order_goods = Db::name('order_goods')->where('order_id', $order['id'])->select();

            foreach ($order_goods as &$item) {
                $stock_key = $item['goods_id'] . '_' . $item['goods_attr_id'];
                if (!isset($stock[$stock_key])) {
                    $stock[$stock_key] = ShopService::getShopStock($item['shop_id'], $item['goods_id'], $item['goods_attr_id']);
                }


                $item['price']        = ShopService::getOrderPurchasePrice($item['goods_id'], $item['goods_attr_id']);
                $item['use_stock']    = min($item['goods_num'], $stock[$stock_key]);
                $total_price          += $item['goods_num'] * $item['price'];
                $item['goods_num']    -= $item['use_stock'];
                $item['amount']       = $item['goods_num'] * $item['price'];
                $item['to_stock_up']  = ShopService::canToStockUp($item['goods_num'], $item['shop_id'], $item['goods_id'], $item['goods_attr_id']);
                $item['stock_amount'] = $item['use_stock'] * $item['price'];

                $stock[$stock_key] -= $item['use_stock'];

                $item=$orderService->thumbUrlRow($item);


                // 统计数据
                $total_amount       += $item['amount'];
                $total_quantity     += $item['goods_num'];
                $total_use_stock    += $item['use_stock'];
                $total_stock_amount += $item['stock_amount'];
            }
            $order['order_goods'] = $order_goods;
            $total_amount         += $order['purchase_freight'];
            $total_shipping_fee   += $order['purchase_freight'];
        }
        $total_price += $total_shipping_fee;

        $this->assign('order_id', $order_id);
        $this->assign('shop_balance', $shop_balance);
        $this->assign('has_shop_pay_pwd', $has_shop_pay_pwd);
        $this->assign('user_balance', $user_balance);
        $this->assign('has_user_pay_pwd', $has_user_pay_pwd);
        $this->assign([
            'orders'             => $orders,
            'total_amount'       => $total_amount,
            'total_quantity'     => $total_quantity,
            'total_use_stock'    => $total_use_stock,
            'total_stock_amount' => $total_stock_amount,
            'total_shipping_fee' => $total_shipping_fee,
            'total_price'        => $total_price,
        ]);

        return $this->fetch();
    }

    //采购订单发货
    public function createPurchaseOrder()
    {
        $shop_id  = session('shopsh_id');
        $order_id = input('post.order_id');
        $type     = input('post.type');
        $paypwd   = input('post.password');

        $lock_key = 'purchase:' . $shop_id;
        LockService::checkLock($lock_key, 2);

        if ($type == 3) {
            return $this->createPurchaseOrderOnline();
        }

        /**
         * 验证支付密码
         */
        if ($type == 1) {//商家余额支付
            $shop_info = Db::name('shop_admin')->where('shop_id', $shop_id)->find();
            if ($shop_info['paypwd'] === '') {
                datamsg(400, '请先设置支付密码');
            }
            if ($shop_info['paypwd'] != pwdEncrypt($paypwd)) {
                datamsg(400, '支付密码错误');
            }
        } elseif ($type == 2) {//进货平台余额
            $user = Db::name('user')->where('shop_id', $shop_id)->find();
            if ($user['paypwd'] === '') {
                datamsg(400, '请先设置支付密码');
            }
            if ($user['paypwd'] != pwdEncrypt($paypwd)) {
                datamsg(400, '支付密码错误');
            }
        }

        //订单信息
        $orders = Db::name('order')->alias('a')
            ->field('a.id,a.ordernumber,a.user_id,a.invite_profit_amount,a.zf_type,a.shouhou,a.send_out,a.freight,a.total_price,a.purchase_freight')
            ->where(['state' => 1, 'fh_status' => 0, 'order_status' => 0, 'is_send_out' => 0])
            ->whereIn('a.id', explode(',', $order_id))
            ->select();
        $stock  = [];//库存列表


        foreach ($orders as $order) {
            $price       = 0;
            $order_goods = Db::name('order_goods')->where('order_id', $order['id'])->select();
            foreach ($order_goods as &$item) {
                $stock_key = $item['goods_id'] . '_' . $item['goods_attr_id'];
                if (!isset($stock[$stock_key])) {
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
            $total_price  = array_sum(array_column($order_goods, 'amount')) + $order['purchase_freight'];


            if ($type == 1) {//商家余额支付
                $shop_wallet = Db::name('shop_wallet')->where('shop_id', $shop_id)->find();
                if (empty($shop_wallet) || $shop_wallet['total_balance'] < $total_price) {
                    datamsg(401, '余额不足');
                }
            } elseif ($type == 2) {//进货平台余额
                if (empty($user) || $user['balance'] < $total_price) {
                    datamsg(401, '余额不足');
                }
            }


            //是否超时发货
            $order_config = Db::name('order_timeout')->where('id', 1)->find();
            if ($order['send_out'] < time()) {
                //超时发货罚款
                $deduct = empty($order_config['send_timeout']) ? 1 : $order_config['send_timeout'];
                // $fine   = round($order['total_price'] * ($deduct / 100), 2);
                $fine   = round($order['total_price'] * ($deduct / 100));
                if (!empty($order_config['send_timeout_max']) && $fine > $order_config['send_timeout_max']) {
                    $fine = $order_config['send_timeout_max'];
                }
                if (!empty($order_config['send_timeout_min']) && $fine < $order_config['send_timeout_min']) {
                    $fine = $order_config['send_timeout_min'];
                }
            }

            // 启动事务
            Db::startTrans();
            try {
                // 判断采购订单是否已存在
                if ((int)Db::name('order_purchase')->where('order_id', $order['id'])->count() > 0) {
                    Log::info('order_purchase表数据已经存在：order_id：' . $order['id']);
                    // 回滚事务
                    Db::rollback();
                    datamsg(400, '采购订单已存在');
                }
                //创建采购订单
                $orderNumber = 'DP' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);

                $data = [
                    'order_number'  => $orderNumber,
                    'shop_id'       => $shop_id,
                    'order_id'      => $order['id'],
                    'total_price'   => $total_price,
                    'addtime'       => time(),
                    'use_stock_num' => $use_stock,
                    'stock_amount'  => $stock_amount,
                    'price'         => $price,
                ];

                $purchase_id = Db::name('order_purchase')->insertGetId($data);

                if ($total_price > 0) {
                    if ($type == 1) {//商家余额支付
                        //减少商家余额
                        Db::name('shop_wallet')->where('shop_id', $shop_id)->setDec('total_balance', $total_price);
                        //优先扣除余额,余额不够扣除佣金
                        if ($shop_wallet['balance'] >= $total_price) {
                            Db::name('shop_wallet')->where('shop_id', $shop_id)->setDec('balance', $total_price);
                        } else {
                            $reduce = $total_price - $shop_wallet['balance'];
                            Db::name('shop_wallet')->where('shop_id', $shop_id)->update(['balance' => 0]);
                            Db::name('shop_wallet')->where('shop_id', $shop_id)->setDec('commission', $reduce);
                        }

                        //添加商家余额变更记录
                        Db::name('shop_detail')->insert([
                            'de_type'      => 2,
                            'zc_type'      => 2,
                            'price'        => $total_price,
                            'table'        => 'order_purchase',
                            'table_id'     => $purchase_id,
                            'shop_id'      => $shop_id,
                            'wat_id'       => $shop_wallet['id'],
                            'before_price' => $shop_wallet['total_balance'],
                            'now_price'    => $shop_wallet['total_balance'] - $total_price,
                            'time'         => time(),
                        ]);
                    } elseif ($type == 2) {//进货平台余额支付
                        //添加进货平台余额变更记录
                        Db::name('user_balance')->insert([
                            'uid'         => $user['id'],
                            'amount'      => $total_price,
                            'old_balance' => $user['balance'],
                            'new_balance' => $user['balance'] - $total_price,
                            'status'      => 2,
                            'type'        => 7,
                            'table'       => 'order_purchase',
                            'table_id'    => $purchase_id,
                            'create_time' => time(),
                        ]);
                        //减少余额
                        Db::name('user')->where('shop_id', $shop_id)->setDec('balance', $total_price);
                    }
                }

                //平台最晚发货时间
                $send_time = empty($order_config['purchase_send_timeout']) ? 72 : $order_config['purchase_send_timeout'];
                $send_time = $send_time * 3600;

                //自动确认收货时间
                $zdsh_time     = empty($order_config['order_confirm']) ? 7 : $order_config['order_confirm'];
                $zdsh_time     = $zdsh_time * 86400;
                $settle_amount = OrderService::getSettleAmount($order);
                //更改订单状态
                Db::name('order_purchase')->where('id', $purchase_id)->update([
                    'state'     => 1,
                    'zf_type'   => $type,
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

                //减去囤货库存
                if ($use_stock > 0) {
                    foreach ($order_goods as $value) {
                        GoodsDiscountService::decShopStock($shop_id, $value['goods_id'], $value['goods_attr_id'], $value['use_stock'], $purchase_id);
                    }
                }

                // 提交事务
                Db::commit();

                try {
                    //商家发货app推送
                    NotificationService::sendAppNotificationByUserId([
                        'user_id' => $order['user_id'],
                        'title' => 'Đơn hàng của bạn đã được giao đi',
                        'body' => 'Người bán đã gửi hàng, đơn hàng đang được vận chuyển. Vui lòng chờ đợi, bạn có thể kiểm tra thông tin vận chuyển trong chi tiết đơn hàng.'
                    ]);
                } catch (\Exception $e) {
                    Log::notice($e);
                }
            } catch (\Exception $e) {
                Log::info('批量发货失败：' . $e->getTraceAsString());
                // 回滚事务
                Db::rollback();
                return json(['status' => 0, 'mess' => '失败']);
            }
        }
        return json(['status' => 1, 'mess' => '成功']);
    }

    //批量提货
    public function buy_send_list()
    {
        $shop_id = session('shopsh_id');
        if (request()->isAjax()) {

            $ids    = input('post.order_id');
            $type   = input('post.type');
            $paypwd = input('post.password');

            if (empty($ids)) {
                datamsg(400, '订单数据错误');
            }

            if ($type == 1) {//商家余额支付
                $shop_info = Db::name('shop_admin')->where('shop_id', $shop_id)->find();
                if ($shop_info['paypwd'] === '') {
                    datamsg(400, '请先设置支付密码');
                }
                if ($shop_info['paypwd'] != pwdEncrypt($paypwd)) {
                    datamsg(400, '支付密码错误');
                }
                $shop_wallet = Db::name('shop_wallet')->where('shop_id', $shop_id)->find();
                if (empty($shop_wallet)) {
                    datamsg(400, '余额不足');
                }
            } elseif ($type == 2) {//进货平台余额
                $user = Db::name('user')->where('shop_id', $shop_id)->find();
                if ($user['paypwd'] === '') {
                    datamsg(400, '请先设置支付密码');
                }
                if ($user['paypwd'] != pwdEncrypt($paypwd)) {
                    datamsg(400, '支付密码错误');
                }
                if (empty($user)) {
                    datamsg(400, '余额不足');
                }
            }
            $idArr = explode(",", $ids);
            if (count($idArr) > 25) {
                datamsg(400, '一次最多可以处理25个订单');
            }
            $success = 0;
            $fail    = 0;
            foreach ($idArr as $key => $id) {
                //订单信息
                $order_info = Db::name('order')->alias('a')
                    ->join('order_goods b', 'b.order_id = a.id')
                    ->field('a.id,a.user_id,a.send_out,a.freight,a.total_price,b.goods_id,b.goods_num,b.goods_attr_id,purchase_freight')
                    ->where('a.id', $id)
                    ->find();

                //商品信息
                $goods = Db::name('goods')->where('id', $order_info['goods_id'])->find();
                $price = OrderService::getOrderPurchasePrice($goods, $order_info);

                $total_price = $price * $order_info['goods_num'] + $order_info['purchase_freight'];
                if ($type == 1) {//商家余额支付
                    $shop_wallet = Db::name('shop_wallet')->where('shop_id', $shop_id)->find();
                    if ($shop_wallet['total_balance'] < $total_price) {
                        $fail++;
                        if ($key == 0) {
                            datamsg(401, '商家余额不足');
                            exit();
                        }
                        break;
                    }
                } elseif ($type == 2) {//进货平台余额
                    if ($user['balance'] < $total_price) {
                        $fail++;
                        if ($key == 0) {
                            datamsg(401, '进货平台余额不足');
                            exit();
                        }
                        break;

                    }
                }
                // 判断采购订单是否已存在
                if ((int)Db::name('order_purchase')->where('order_id', $order_info['id'])->count() > 0) {
                    $fail++;
                    Log::info('order_purchase表数据已经存在：order_id：' . $order_info['id']);
                    continue;
                }

                //是否超时发货
                $order_config = Db::name('order_timeout')->where('id', 1)->find();
                if ($order_info['send_out'] < time()) {
                    //超时发货罚款
                    $deduct = empty($order_config['send_timeout']) ? 1 : $order_config['send_timeout'];
                    $fine   = round($order_info['total_price'] * ($deduct / 100), 2);
                    if (!empty($order_config['send_timeout_max']) && $fine > $order_config['send_timeout_max']) {
                        $fine = $order_config['send_timeout_max'];
                    }
                    if (!empty($order_config['send_timeout_min']) && $fine < $order_config['send_timeout_min']) {
                        $fine = $order_config['send_timeout_min'];
                    }
                }

                //平台最晚发货时间
                $send_time = empty($order_config['purchase_send_timeout']) ? 72 : $order_config['purchase_send_timeout'];
                $send_time = $send_time * 3600;

                //自动确认收货时间
                $zdsh_time = empty($order_config['order_confirm']) ? 7 : $order_config['order_confirm'];
                $zdsh_time = $zdsh_time * 86400;

                //订单结算金额
                $settle_amount = OrderService::getSettleAmount($order_info);

                // 启动事务
                Db::startTrans();
                try {

                    //创建采购订单
                    $orderNumber = 'DP' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
                    $data        = [
                        'order_number' => $orderNumber,
                        'shop_id'      => $shop_id,
                        'order_id'     => $order_info['id'],
                        'total_price'  => $total_price,
                        'addtime'      => time(),
                        'price'        => $price,
//                        'state' => 1,
//                        'zf_type' => 1,
//                        'pay_time' => time(),
//                        'send_time' => time() + $send_time,
                    ];

                    $purchase = Db::name('order_purchase')->insertGetId($data);

                    if ($type == 1) {//商家余额支付
                        //减少商家余额
                        Db::name('shop_wallet')->where('shop_id', $shop_id)->setDec('total_balance', $total_price);
                        //优先扣除余额,余额不够扣除佣金
                        if ($shop_wallet['balance'] >= $total_price) {
                            Db::name('shop_wallet')->where('shop_id', $shop_id)->setDec('balance', $total_price);
                        } else {
                            $reduce = $total_price - $shop_wallet['balance'];
                            Db::name('shop_wallet')->where('shop_id', $shop_id)->update(['balance' => 0]);
                            Db::name('shop_wallet')->where('shop_id', $shop_id)->setDec('commission', $reduce);
                        }

                        //添加商家余额变更记录
                        Db::name('shop_detail')->insert([
                            'de_type'      => 2,
                            'zc_type'      => 2,
                            'price'        => $total_price,
                            'table'        => 'order_purchase',
                            'table_id'     => $purchase,
                            'shop_id'      => $shop_id,
                            'wat_id'       => $shop_wallet['id'],
                            'before_price' => $shop_wallet['total_balance'],
                            'now_price'    => $shop_wallet['total_balance'] - $total_price,
                            'time'         => time(),
                        ]);
                    } elseif ($type == 2) {//进货平台余额支付
                        //添加进货平台余额变更记录
                        Db::name('user_balance')->insert([
                            'uid'         => $user['id'],
                            'amount'      => $total_price,
                            'old_balance' => $user['balance'],
                            'new_balance' => $user['balance'] - $total_price,
                            'status'      => 2,
                            'type'        => 7,
                            'table'       => 'order_purchase',
                            'table_id'    => $purchase,
                            'create_time' => time(),
                        ]);
                        //减少余额
                        Db::name('user')->where('shop_id', $shop_id)->setDec('balance', $total_price);
                    }
                    //更改订单状态
                    Db::name('order_purchase')->where('id', $purchase)->update([
                        'state'     => 1,
                        'zf_type'   => $type,
                        'pay_time'  => time(),
                        'send_time' => time() + $send_time,
                    ]);
                    Db::name('order')->where('id', $id)->update([
                        'fh_status'     => 1,
                        'fh_time'       => time(),
                        'is_fine'       => empty($fine) ? 0 : 1,
                        'fine'          => empty($fine) ? 0 : $fine,
                        'zdsh_time'     => time() + $zdsh_time,
                        'settle_amount' => $settle_amount,
                    ]);

                    // 提交事务
                    Db::commit();
                    $success++;
                    //商家发货app推送
                    NotificationService::sendAppNotificationByUserId([
                        'user_id' => $order_info['user_id'],
                        'title' => 'Đơn hàng của bạn đã được giao đi',
                        'body' => 'Người bán đã gửi hàng, đơn hàng đang được vận chuyển. Vui lòng chờ đợi, bạn có thể kiểm tra thông tin vận chuyển trong chi tiết đơn hàng.'
                    ]);
                } catch (\Exception $e) {
                    Log::info('批量发货失败：' . $e->getTraceAsString());
                    $fail++;
                    Db::rollback();
                }
            }

            if ($success > 0) {
                if ($fail > 0) {
                    return json(['status' => 401, 'mess' => '由于金额不足,部分订单处理失败请刷新查看']);
                } else {
                    return json(['status' => 1, 'mess' => '恭喜你,所选订单全部处理成功']);
                }
            } else {
                return json(['status' => 0, 'mess' => '失败']);
            }

        } else {

            $id = input('id');

            // 商家余额
            $shop_balance = Db::name('shop_wallet')->where('shop_id', $shop_id)->value('total_balance');
            // 是否设置商家支付密码
            $has_shop_pay_pwd = (string)Db::name('shop_admin')->where('shop_id', $shop_id)->value('paypwd') !== '';
            //进货平台余额
            ['balance' => $user_balance, 'paypwd' => $user_pay_pwd] = Db::name('user')->where('shop_id', $shop_id)->field(['balance', 'paypwd'])->find();
            $has_user_pay_pwd = (string)$user_pay_pwd !== '';
            unset($user_pay_pwd);

            //订单信息
            $orders = Db::name('order')
                ->where('id', 'in', explode(',', $id))
                ->where(['state' => 1, 'fh_status' => 0, 'order_status' => 0, 'is_send_out' => 0])
                ->where('shop_id', $shop_id)
                ->where('supplier_id', 0)
                ->where('shouhou', 0)
                ->field('id,coupon_id,coupon_str,goods_price,freight,tax_price,youhui_price,total_price,purchase_freight,ordernumber')
                ->select();

            $all = ['goods_num' => 0, 'freight' => 0, 'tax_price' => 0, 'dan_price' => 0];
            foreach ($orders as $key => $order) {

                //订单商品信息
                $order_goods = Db::name('order_goods')->where('order_id', $order['id'])->find();
                $goods_info  = Db::name('goods')->where('id', $order_goods['goods_id'])->find();
//                // 平台售价
//                $price = $goods_info['shop_price'];
//                if ((int)$goods_info['hasoption'] === 1) {
//                    //多规格售价
//                    $option = (new GoodsOption())->getGoodsOption($order_goods['goods_id'], $order_goods['goods_attr_id']);
//                    $price  = $option['shop_price'];
//                    unset($option);
//                }
//                $price                += $goods_info['tax_price'];
                $price = OrderService::getOrderPurchasePrice($goods_info, $order_goods);
                $goodsTotalPrice      = $price * $order_goods['goods_num'] + $order['freight'];
                $order['total_price'] = $goodsTotalPrice;
                $order['goods_id']    = $order_goods['goods_id'];
                $order['goods_name']  = $order_goods['goods_name'];
                $order['goods_num']   = $order_goods['goods_num'];
                $order['goods']       = $order_goods;
                $orders[$key]         = $order;
                $all['goods_num']     += $order_goods['goods_num'];
                $all['freight']       += $order['freight'];
                $all['tax_price']     += $order['tax_price'];
                $all['total_price']   += $order['total_price'];
            }
            $this->assign('all', $all);
            $this->assign('orders', $orders);
            $this->assign('shop_balance', $shop_balance);
            $this->assign('user_balance', $user_balance);

            $this->assign('has_shop_pay_pwd', $has_shop_pay_pwd);
            $this->assign('user_balance', $user_balance);
            $this->assign('has_user_pay_pwd', $has_user_pay_pwd);

            return $this->fetch();

        }
    }


    public function express_list()
    {
        $shop_id  = session('shopsh_id');
        $order_id = input('id');

        //订单信息
        $order = Db::name('order')->where('id', $order_id)->find();
        //订单物流
        $order_wuliu = Db::name('order_wuliu')->where('order_id', $order_id)->find();
        $logistics   = Db::name('logistics')->where(['log_name' => $order_wuliu['ps_name']])->find();
        $phone       = substr($order['telephone'], -4);
        // $res = https_request('https://yyunion.bbcubest.com/Common/Upload/getExpressList',['ps_name'=>$order_wuliu['ps_name'],'ps_num'=>$order_wuliu['ps_num'],'ps_company_code'=>$logistics['kdniao_code'],'ps_phone'=>$phone]);
        // $res = json_decode($res,true);
        // $express_list = [];
        // if($res['status']==200){
        //     $express_list = $res['data'];
        // }
        $express_list = getExpressList($order_wuliu['ps_num'], $logistics['kdniao_code'], $phone);
        $this->assign('order_id', $order_id);
        $this->assign('order_wuliu', $order_wuliu);
        $this->assign('express_list', $express_list);
        return $this->fetch();
    }

    public function toStockUp()
    {
        $shop_id = session('shopsh_id');
        // 商家余额
        $shop_balance = Db::name('shop_wallet')->where('shop_id', $shop_id)->value('total_balance');
        // 是否设置商家支付密码
        $has_shop_pay_pwd = (string)Db::name('shop_admin')->where('shop_id', $shop_id)->value('paypwd') !== '';
        //进货平台余额
        // $user_balance = Db::name('user')->where('shop_id', $shop_id)->value('balance');
        ['balance' => $user_balance, 'paypwd' => $user_pay_pwd] = Db::name('user')->where('shop_id', $shop_id)->field(['balance', 'paypwd'])->find();
        $has_user_pay_pwd = (string)$user_pay_pwd !== '';
        unset($user_pay_pwd);
        $this->assign([
            'shop_balance'     => $shop_balance,
            'user_balance'     => $user_balance,
            'has_shop_pay_pwd' => $has_shop_pay_pwd,
        ]);
        return $this->fetch();
    }

    public function createPurchaseOrderOnline()
    {
        $shop_id  = session('shopsh_id');
        $order_id = input('post.order_id');
        $type     = input('post.type');

        //订单信息
        $orders       = Db::name('order')->alias('a')
            ->field('a.id,a.ordernumber,a.user_id,a.invite_profit_amount,a.zf_type,a.shouhou,a.send_out,a.freight,a.total_price,a.purchase_freight')
            ->where(['state' => 1, 'fh_status' => 0, 'order_status' => 0, 'is_send_out' => 0])
            ->whereIn('a.id', explode(',', $order_id))
            ->select();
        $stock        = [];//库存列表
        $total_amount = 0;//订单总价
        $purchase_ids = [];
        $url = '';

        // 启动事务
        Db::startTrans();
        try {
            foreach ($orders as $order) {
                $purchase = Db::name('order_purchase')->where('order_id', $order['id'])->find();
                if ($purchase != null) {
                    //删除采购订单，囤货库存退回
                    GoodsDiscountService::incShopStockFromPurchase($purchase['id'], $purchase['use_stock_num']);
                    Db::name('order_purchase')->where('id', $purchase['id'])->delete();
                }


                $price       = 0;
                $order_goods = Db::name('order_goods')->where('order_id', $order['id'])->select();
                foreach ($order_goods as &$item) {
                    $stock_key = $item['goods_id'] . '_' . $item['goods_attr_id'];
                    if (!isset($stock[$stock_key])) {
                        $stock[$stock_key] = ShopService::getShopStock($item['shop_id'], $item['goods_id'], $item['goods_attr_id']);
                    }

                    $item['price']        = ShopService::getOrderPurchasePrice($item['goods_id'], $item['goods_attr_id']);
                    $item['use_stock']    = min($item['goods_num'], $stock[$stock_key]);
                    $item['goods_num']    -= $item['use_stock'];
                    $item['amount']       = $item['goods_num'] * $item['price'];
                    $item['stock_amount'] = $item['use_stock'] * $item['price'];
                    $price                = $item['price'];

                    $stock[$stock_key] -= $item['use_stock'];
                }


                $use_stock    = array_sum(array_column($order_goods, 'use_stock'));//囤货抵扣
                $stock_amount = array_sum(array_column($order_goods, 'stock_amount'));//抵扣金额
                $total_price  = array_sum(array_column($order_goods, 'amount')) + $order['purchase_freight'];
                $total_amount += $total_price;


                //创建采购订单
                $orderNumber = 'DP' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);

                $data = [
                    'order_number'  => $orderNumber,
                    'shop_id'       => $shop_id,
                    'order_id'      => $order['id'],
                    'total_price'   => $total_price,
                    'addtime'       => time(),
                    'use_stock_num' => $use_stock,
                    'stock_amount'  => $stock_amount,
                    'price'         => $price,
                ];

                $purchase_id = Db::name('order_purchase')->insertGetId($data);
                $purchase_ids[] = $purchase_id;


                //减去囤货库存
                if ($use_stock > 0) {
                    foreach ($order_goods as $value) {
                        GoodsDiscountService::decShopStock($shop_id, $value['goods_id'], $value['goods_attr_id'], $value['use_stock'], $purchase_id);
                    }
                }
            }


            $order_set_id = Db::name('order_purchase_set')->insertGetId([
                'total_amount' => $total_amount,
                'created_at'   => date('Y-m-d H:i:s'),
            ]);
            Db::name('order_purchase')->whereIn('id', $purchase_ids)->update([
                'order_set_id' => $order_set_id,
            ]);


            if ($total_amount > 0) {
                $payService = new PayForGPayService();
                $url = $payService->pay([
                    'order_id'   => $order_set_id,
                    'user_id'    => $shop_id,
                    'amount'     => $total_amount,
                    'back_url'   => 'https://' . $_SERVER['HTTP_HOST'] . '/shop/order/lst',
                    'order_type' => 'order_purchase',
                ]);
            }

            // 提交事务
            Db::commit();
        } catch (\Exception $e) {
            log::info($e->getTraceAsString());
            // 回滚事务
            Db::rollback();
            return json(['status' => 0, 'mess' => '失败']);
        }
        return json(['status' => 1, 'mess' => '成功', 'data' => ['url' => $url]]);
    }
}
