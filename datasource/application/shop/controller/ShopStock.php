<?php

namespace app\shop\controller;

use app\Service\GoodsDiscountService;
use app\Service\LockService;
use app\Service\PayForGPayService;
use app\Service\PayForNinePayService;
use app\Service\ShopService;
use app\Service\ShopWalletService;
use app\Service\UserWalletService;
use think\Db;
use think\Exception;
use think\Log;

class ShopStock extends Common
{
    public function lst()
    {
        $shop_id                = session('shopsh_id');
        $where['order.shop_id'] = ['=', $shop_id];


        $start    = input('start/s', '');
        $end      = input('end/s', '');
        $goods_id = input('goods_id');

        if ($start !== '') {
            $where['order.pay_time'][] = ['>=', strtotime($start)];
        }

        if ($end !== '') {
            $where['order.pay_time'][] = ['<', strtotime($end)];
        }

        if ($goods_id != '') {
            $where['order.goods_id'] = ['=', $goods_id];
        }

        $field = [
            'order.*',
            'goods.goods_name',
        ];
        $list  = Db::name('stock_up_order')->alias('order')
            ->join('sp_goods goods', 'order.goods_id = goods.id', 'LEFT')
            ->field(implode(',', $field))
            ->where('order_status', 2)
            ->where($where)
            ->order('order.id desc')
            ->paginate(25, false, ['query' => request()->param()])
            ->each(function ($item) {
                $item['stock'] = Db::name('shop_stock')->alias('stock')
                    ->join('sp_goods_option option', 'option.id = stock.option_id', 'LEFT')
                    ->field('stock.id,stock.stock,stock.total,IFNULL(option.title, "' . GoodsDiscountService::getOptionDefaultName() . '") as title')
                    ->where('order_id', $item['id'])->select();
                $item['can_recovery'] = GoodsDiscountService::canRecovery($item);
                return $item;
            });

        $this->assign('pnum', input('page/d', 1));
        $this->assign('page', $list->render());// 赋值分页输出
        $this->assign('list', $list);          // 赋值数据集
        $this->assign('query', request()->param());
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }


    public function createOrderSingleGoods()
    {

        $lock_key = 'ShopStock:createOrderSingleGoods:'.session('shopsh_id');
        LockService::checkLock($lock_key, 5);

        $data                 = input('post.');
        $shopId               = session('shopsh_id');
        $payment              = input('post.payment');
        $password             = input('post.password');
        $goodsDiscountService = new GoodsDiscountService();
        $priceData            = $goodsDiscountService->getGoodsDiscountPrice($data['goods_id'], $data['sku']);
        $pay_url              = '';

        if (!isset($data['sku'])) {
            api_throw('参数错误');
        }
        if (array_sum(array_column($data['sku'], 'quantity')) <= 0) {
            api_throw('请选择购买数量');
        }


        if (!in_array($payment, [1, 2, 3])) {
            api_throw('请选择支付方式');
        }
        if ($payment == 1) {
            $shop_info = Db::name('shop_admin')->where('shop_id', $shopId)->find();
            if ($shop_info['paypwd'] === '') {
                api_throw('请先设置支付密码');
            }
             if ($shop_info['paypwd'] != pwdEncrypt($password)) {
                 api_throw('支付密码错误');
             }
            $shop_wallet = Db::name('shop_wallet')->where('shop_id', $shopId)->find();
            if (empty($shop_wallet) || $shop_wallet['total_balance'] < $priceData['amount']) {
                api_throw('余额不足');
            }
        } elseif ($payment == 2) {
            $user = Db::name('user')->where('shop_id', $shopId)->find();
            if ($user['paypwd'] === '') {
                api_throw('请先设置支付密码');
            }
            if ($user['paypwd'] != pwdEncrypt($password)) {
                api_throw('支付密码错误');
            }
            if (empty($user) || $user['balance'] < $priceData['amount']) {
                api_throw('余额不足');
            }
        }

        $order = [
            'order_no'      => GoodsDiscountService::getOrderNo(),
            'shop_id'       => $shopId,
            'order_status'  => 1,
            'goods_id'      => $data['goods_id'],
            'total_amount'  => $priceData['amount'],
            'original_amount'  => $priceData['original_amount'],
            'created_at'    => date('Y-m-d H:i:s'),
            'stock_info'    => json_encode($priceData['sku']),
            'recovery_rate' => $priceData['recovery_rate'],
            'recovery_time' => GoodsDiscountService::generateRecoveryTime()
        ];

        try {
            Db::startTrans();
            $order_id = Db::name('stock_up_order')->insertGetId($order);

            //减少库存
            $goodsDiscountService->decStock($priceData['sku']);


            if ($payment == 1) {
                $shopWalletService = new ShopWalletService();
                //减少商家余额
                $shopWalletService->decBalance($priceData['amount'], $shopId, 'stock_up_order', $order_id);
                //更新订单状态
                $goodsDiscountService->updateOrderStatus($order_id, 2);
                //增加商家库存
                $goodsDiscountService->storeShopStock($priceData['sku'], $order_id, $shopId, $data['goods_id']);
            } elseif ($payment == 2) {
                $userWalletService = new UserWalletService();
                //减少bbcb余额
                $userWalletService->decBalance($priceData['amount'], $shopId, 'stock_up_order', $order_id);
                //更新订单状态
                $goodsDiscountService->updateOrderStatus($order_id, 2);
                //增加商家库存
                $goodsDiscountService->storeShopStock($priceData['sku'], $order_id, $shopId, $data['goods_id']);
            }
            Db::commit();

//            if ($payment == 3) {
//                $payService = new PayForNinePayService();
//                $pay_url    = $payService->pay([
//                    'user_id'    => Db::name('member')->where('shop_id', $shopId)->value('id'),
//                    'order_id'   => $order_id,
//                    'amount'     => $order['total_amount'],
//                    'back_url'   => 'https://' . $_SERVER['HTTP_HOST'] . '/shop/',
//                    'order_type' => 'stock_up_order',
//                ]);
//            }
            if ($payment == 3) {
                $payService = new PayForGPayService();
                $pay_url = $payService->pay([
                    'order_id' => $order_id,
                    'user_id' => $shopId,
                    'amount' => $order['total_amount'],
                    'back_url' => 'https://' . $_SERVER['HTTP_HOST'] . '/shop/shop_detail/lst',
                    'order_type' => 'stock_up_order',
                ]);
                return api_return(['status'=>200,'pay_url' => $pay_url]);
            }
            return api_return(['status'=>200]);
        } catch (Exception $e) {
            log::info("囤货错误提示：" . $e->getTraceAsString());
            Db::rollback();
            return api_throw($e->getMessage());
        }
    }

    public function createOrder()
    {
        $shop_id  = session('shopsh_id');
        $data     = input('post.');
        $payment  = input('post.payment');
        $password = input('post.password');

        $lock_key = 'ShopStock:createOrder:' . $shop_id;
        LockService::checkLock($lock_key, 6);

        if (!in_array($payment, [1, 2, 3])) {
            api_throw('请选择支付方式');
        }
//        if ($payment == 1) {
//            $shop_info = Db::name('shop_admin')->where('shop_id', $shop_id)->find();
//            if ($shop_info['paypwd'] === '') {
//                api_throw('请先设置支付密码');
//            }
//            if ($shop_info['paypwd'] != pwdEncrypt($password)) {
//                api_throw('支付密码错误');
//            }
//        } elseif ($payment == 2) {
//            $user = Db::name('user')->where('shop_id', $shop_id)->find();
//            if ($user['paypwd'] === '') {
//                api_throw('请先设置支付密码');
//            }
//            if ($user['paypwd'] != pwdEncrypt($password)) {
//                api_throw('支付密码错误');
//            }
//        }

        $goods_list           = $data['goods_list'];
        $goodsDiscountService = new GoodsDiscountService();
        $total_amount         = 0;
        foreach ($goods_list as &$item) {
            $priceData          = $goodsDiscountService->getGoodsDiscountPrice($item['goods_id'], $item['sku']);
            $total_amount       += $priceData['amount'];
            $item['price_data'] = $priceData;
        }


        $pay_url = '';


        if (!in_array($payment, [1, 2, 3])) {
            api_throw('请选择支付方式');
        }
        if ($payment == 1) {
            $shop_wallet = Db::name('shop_wallet')->where('shop_id', $shop_id)->find();
            if (empty($shop_wallet) || $shop_wallet['total_balance'] < $total_amount) {
                api_throw('余额不足');
            }
        } elseif ($payment == 2) {
            $user = Db::name('user')->where('shop_id', $shop_id)->find();
            if (empty($user) || $user['balance'] < $total_amount) {
                api_throw('余额不足');
            }
        }


        try {
            Db::startTrans();

            $order_set = [
                'order_no'     => GoodsDiscountService::getOrderNo('AS'),
                'total_amount' => $total_amount,
                'created_at'   => date('Y-m-d H:i:s'),
            ];

            $order_set_id = Db::name('stock_up_order_set')->insertGetId($order_set);

            if ($payment == 3) {
                $payService = new PayForNinePayService();
                $pay_url    = $payService->pay([
                    'user_id'    => Db::name('member')->where('shop_id', $shop_id)->value('id'),
                    'order_id'   => $order_set_id,
                    'amount'     => $total_amount,
                    'back_url'   => 'https://' . $_SERVER['HTTP_HOST'] . '/shop/',
                    'order_type' => 'stock_up_order_set',
                ]);
            }

            foreach ($goods_list as $goods) {
                $order    = [
                    'order_no'      => GoodsDiscountService::getOrderNo(),
                    'shop_id'       => $shop_id,
                    'order_status'  => 1,
                    'goods_id'      => $goods['goods_id'],
                    'total_amount'  => $goods['price_data']['amount'],
                    'original_amount'  => $goods['price_data']['original_amount'],
                    'created_at'    => date('Y-m-d H:i:s'),
                    'stock_info'    => json_encode($goods['sku']),
                    'order_set_id'  => $order_set_id,
                    'recovery_rate' => $goods['price_data']['recovery_rate'],
                    'recovery_time' => GoodsDiscountService::generateRecoveryTime()
                ];
                $order_id = Db::name('stock_up_order')->insertGetId($order);

                //减少库存
                $goodsDiscountService->decStock($goods['price_data']['sku']);

                if ($payment == 1) {
                    $shopWalletService = new ShopWalletService();
                    //减少商家余额
                    $shopWalletService->decBalance($goods['price_data']['amount'], $shop_id, 'stock_up_order', $order_id);
                    //更新订单状态
                    $goodsDiscountService->updateOrderStatus($order_id, 2);
                    //增加商家库存
                    $goodsDiscountService->storeShopStock($goods['price_data']['sku'], $order_id, $shop_id, $goods['goods_id']);
                } elseif ($payment == 2) {
                    $userWalletService = new UserWalletService();
                    //减少bbcb余额
                    $userWalletService->decBalance($goods['price_data']['amount'], $shop_id, 'stock_up_order', $order_id);
                    //更新订单状态
                    $goodsDiscountService->updateOrderStatus($order_id, 2);
                    //增加商家库存
                    $goodsDiscountService->storeShopStock($goods['price_data']['sku'], $order_id, $shop_id, $goods['goods_id']);
                }
            }
            Db::commit();


            return api_return(['pay_url' => $pay_url]);
        } catch (Exception $e) {
            Db::rollback();
            return api_throw($e->getMessage());
        }
    }

    public function info()
    {
        $id      = input('id');
        $shop_id = session('shopsh_id');

        $info = Db::name('shop_stock')->alias('stock')
            ->join('sp_goods_option option', 'option.id = stock.option_id', 'LEFT')
            ->field('stock.id,stock.stock,stock.total,IFNULL(option.title, "' . GoodsDiscountService::getOptionDefaultName() . '") as title')
            ->where('stock.order_id', $id)
            ->where('stock.shop_id', $shop_id)
            ->select();

        $ids = array_column($info, 'id');


        $logs = Db::name('shop_stock_log')
            ->alias('log')
            ->join('sp_goods_option option', 'option.id = log.option_id', 'LEFT')
            ->field('log.*, IFNULL(option.title, "' . GoodsDiscountService::getOptionDefaultName() . '") as title')
            ->whereIn('stock_id', $ids)
            ->order('id desc')
            ->paginate(20)
            ->each(function ($item) {
                $item['source'] = lang($item['source']);
                return $item;
            });

        $this->assign([
            'info' => $info,
            'logs' => $logs,
            'page' => $logs->render(),
        ]);
        return $this->fetch();
    }

    public function recovery()
    {
        $order   = Db::name('stock_up_order')->where('id', input('id'))->find();
        $shop_id = session('shopsh_id');
        if ($order == null) {
            return api_throw('订单不存在');
        }
        if ($order['recovery_time'] > time()) {
            return api_throw('未到回收时间');
        }
        if ($order['order_status'] == 3) {
            return api_throw('订单已回收');
        }

        try {
            Db::startTrans();

            $stock  = Db::name('shop_stock')->where('order_id', $order['id'])->select();
            $amount = 0;
            foreach ($stock as $item) {
                $amount += $item['stock'] * $item['price'];
            }
            if ($amount <= 0) {
                return api_throw('没有可回收库存');
            }
            $amount = $amount * $order['recovery_rate'] / 100;

            $shopWalletService = new ShopWalletService();

            GoodsDiscountService::recovery($stock, $order['id']);

            $shopWalletService->incBalance($amount, $shop_id, 'stock_up_order', $order['id']);

            Db::commit();
            return api_return();
        } catch (Exception $e) {
            Db::rollback();
            return api_throw($e->getMessage());
        }
    }

    public function orderGoodsStock()
    {
        $shop_id = session('shopsh_id');
        $ids     = input('ids/a');
        $orders  = [];

        foreach ($ids as $item) {
            $order = Db::name('order')->where('id', $item)->find();
            if ($order == null || count($order) == 0) {
                return api_throw('订单不存在');
            }
            $orders[] = $order;
        }
        $ids = array_column($orders, 'id');

        $arr = (new ShopService())->orderGoodsStock($ids, $shop_id, $orders);
        return api_return($arr);
    }

    public function toStockUp()
    {
        $shop_id   = session('shopsh_id');
        $ids       = input('ids/a');
        $lang_code = input('lang_code', 'vnm');
        $orders    = [];

        foreach ($ids as $item) {
            $order = Db::name('order')->where('id', $item)->find();
            if ($order == null || count($order) == 0) {
                return api_throw('订单不存在');
            }
            $orders[] = $order;
        }
        $ids = array_column($orders, 'id');
        $arr = (new ShopService())->toStockUp($ids, $shop_id, $lang_code);
        return api_return($arr);
    }

    public function stockInfo()
    {
        $shop_id = session('shopsh_id');
        $order   = Db::name('stock_up_order')->where('shop_id', $shop_id)->where('id', input('id'))->find();

        $shop_stock = Db::name('shop_stock')->alias('stock')
            ->join('sp_goods_option option', 'option.id = stock.option_id', 'LEFT')
            ->field('stock.id,stock.stock,stock.price,stock.total,IFNULL(option.title, "' . GoodsDiscountService::getOptionDefaultName() . '") as title')
            ->where('order_id', $order['id'])->select();

        $amount = 0;
        foreach ($shop_stock as $item) {
            $order['stock'] += $item['stock'];
            $amount         += $item['stock'] * $item['price'];
        }

//        $order['total_amount']    = number_format($order['total_amount']);
        $order['recovery_amount'] = $amount * $order['recovery_rate'] / 100;
        $this->assign([
            'order'      => $order,
            'shop_stock' => $shop_stock,
            'currency'   => $this->currency,
        ]);
        return $this->fetch();
    }

    public function order_list()
    {
        $where      = [];
        $shop_id                = session('shopsh_id');
        $where['order.shop_id'] = ['=', $shop_id];


        $start      = input('start/s', '');
        $end        = input('end/s', '');
        $goods_id   = input('goods_id');
        $order_id   = input('order_id');
        $shop_id    = input('shop_id');
        $goods_name = input('goods_name');
        $pnum       = input('page/d', 1);

        if ($start !== '') {
            $where['order.pay_time'][] = ['>=', strtotime($start)];
        }

        if ($end !== '') {
            $where['order.pay_time'][] = ['<', strtotime($end)];
        }

        if ($goods_id != '') {
            $where['order.goods_id'] = ['=', $goods_id];
        }

        if ($order_id != '') {
            $where['order.id'] = ['=', $order_id];
        }

        if ($shop_id != '') {
            $where['order.shop_id'] = ['=', $shop_id];
        }
        if ($goods_name != '') {
            $goods_id = Db::name('goods')->where('goods_name', 'like', '%' . $goods_name . '%')->value('id');
            if ($goods_id != null) {
                $where['order.goods_id'] = ['=', $goods_id];
            }
        }


        $field = [
            'order.*',
            'goods.goods_name',
            'goods.thumb_url',
            'shop.shop_name',
        ];

        $list = Db::name('stock_up_order')->alias('order')
            ->join('sp_shops shop', 'order.shop_id = shop.id', 'LEFT')
            ->join('sp_goods goods', 'order.goods_id = goods.id', 'LEFT')
            ->where('order_status', 2)
            ->where($where)
            ->field(implode(',', $field))
            ->order('id desc')
            ->paginate()
            ->each(function ($item) {
                $item['stock_info'] = json_decode($item['stock_info'], true);
                foreach ($item['stock_info'] as &$v) {
                    $v['title'] = $v['option_id'] == 0
                        ? GoodsDiscountService::getOptionDefaultName()
                        : Db::name('goods_option')->where('id', $v['option_id'])->value('title');
                }
//                $item['total_amount'] = number_format($item['total_amount']);
//                $item['original_amount'] = number_format($item['original_amount']);

                return $item;
            });

        $this->assign([
            'list'  => $list,
            'pnum'  => $pnum,
            'query' => request()->param(),
            'page'  => $list->render(),
        ]);


        return $this->fetch();
    }
}
