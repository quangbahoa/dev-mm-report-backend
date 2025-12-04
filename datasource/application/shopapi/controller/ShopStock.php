<?php

namespace app\shopapi\controller;

use app\api\model\GoodsOption;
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
use function app\internal\moneyFormatAmount;
use function app\internal\moneyFormatAmounts;

class ShopStock extends Common
{
    public function orderGoodsStock()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $shop_id  = $tokenRes['shop_id'];
        $order_no = input('order_number/a');
        $orders   = [];

        foreach ($order_no as $item) {
            $order = Db::name('order')->where('ordernumber', $item)->find();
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
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $shop_id   = $tokenRes['shop_id'];
        $ids       = input('ids/a');
        $lang_code = input('lang_code', 'vnm');
//        $orders    = [];

        foreach ($ids as $item) {
            $order = Db::name('order')->where('id', $item)->find();
            if ($order == null || count($order) == 0) {
                return api_throw('订单不存在');
            }
//            $orders[] = $order;
        }
//        $ids = array_column($orders, 'id');
        $arr = (new ShopService())->toStockUp($ids, $shop_id, $lang_code);

        // 金额格式化
        $arr['total_amount_format'] = moneyFormatAmount($arr['total_amount']);

        foreach ($arr['goods_list'] as &$v) {
            foreach ($v['sku'] as &$v1) {
                // 金额格式化
                $v1['price_format'] = moneyFormatAmount($v1['price']);
            }

            // 金额格式化
            $v['price_data'] = array_merge($v['price_data'], moneyFormatAmounts(
                array_intersect_key($v['price_data'], array_flip(['amount', 'original_amount', 'tax_price', 'youhui_price']))
            ));
        }

        return api_return($arr);
    }

    public function createOrder()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $shop_id  = $tokenRes['shop_id'];
        $data     = input('post.');
        $payment  = input('post.payment');
        $password = input('post.password');

        $lock_key = 'ShopStock:createOrder:' . $shop_id;
        LockService::checkLock($lock_key, 6);

        if (!in_array($payment, [1, 2, 3])) {
            api_throw('请选择支付方式');
        }
        if ($payment == 1) {
            $shop_info = Db::name('shop_admin')->where('shop_id', $shop_id)->find();
            if ($shop_info['paypwd'] === '') {
                api_throw('请先设置支付密码');
            }
            if ($shop_info['paypwd'] != pwdEncrypt($password)) {
                api_throw('支付密码错误');
            }
        } elseif ($payment == 2) {
            $user = Db::name('user')->where('shop_id', $shop_id)->find();
            if ($user['paypwd'] === '') {
                api_throw('请先设置支付密码');
            }
            if ($user['paypwd'] != pwdEncrypt($password)) {
                api_throw('支付密码错误');
            }
        }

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
//                $payService = new PayForNinePayService();
//                $pay_url    = $payService->pay([
//                    'user_id'    => Db::name('member')->where('shop_id', $shop_id)->value('id'),
//                    'order_id'   => $order_set_id,
//                    'amount'     => $total_amount,
//                    'back_url'   => 'https://' . $_SERVER['HTTP_HOST'] . '/shop/',
//                    'order_type' => 'stock_up_order_set',
//                ]);

                $payService = new PayForGPayService();
                $pay_url = $payService->pay([
                    'order_id' => $order_set_id,
                    'user_id' => $shop_id,
                    'amount' => $total_amount,
                    'back_url' => 'https://' . $_SERVER['HTTP_HOST'] . '/shop/',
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

    public function calculatePrice()
    {
        $data = input('goods_list/a');
        $goods_list  = [];
        $shopService = new ShopService();

        foreach ($data as $item) {
            if ($item['checked'] == true) {
                $goods_list[] = $item;
            }
        }
        $goods_list = $shopService->calculatePrice($goods_list);
        foreach ($data as &$item) {
            $result = array_filter($goods_list, function ($value) use ($item) {
                return $value['goods_id'] == $item['goods_id'];
            });

            if (count($result) > 0) {
                $result = $result[0];

                $result['checked'] = true;
                $item              = $result;
            }

            // 金额格式化
            $item['price_data'] = array_merge($item['price_data'], moneyFormatAmounts(
                array_intersect_key($item['price_data'], array_flip(['amount', 'original_amount', 'tax_price', 'youhui_price']))
            ));
        }
        $total_amount   = array_sum(array_column(array_column($goods_list, 'price_data'), 'amount'));
        $total_quantity = array_sum(array_column(array_column($goods_list, 'price_data'), 'quantity'));
        datamsg(200, 'success', [
            'goods_list'     => $data,
            'total_amount'   => $total_amount,
            // 金额格式化
            'total_amount_format'   => moneyFormatAmount($total_amount),
            'total_quantity' => $total_quantity,
        ]);
    }

    public function shopStockList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $shop_id = $tokenRes['shop_id'];

        $field = [
            'order.id',
            'order.order_no',
            'order.pay_time',
            'order.order_status',
            'order.original_amount',
            'order.total_amount',
            'order.recovery_time',
            'goods.goods_name',
            'goods.thumb_url',
        ];

        $item_field = [
            'shop_stock.total',
            'shop_stock.stock',
            'IFNULL(option.title, "' . GoodsDiscountService::getOptionDefaultName() . '") as title',
        ];

        $list = Db::name('stock_up_order')->alias('order')
            ->join('goods goods', 'goods.id = order.goods_id', 'LEFT')
            ->field(implode(',', $field))
            ->where('order.shop_id', $shop_id)
            ->where('order_status', 2)
            ->order('pay_time desc')
            ->paginate(20)
            ->each(function ($item) use ($item_field) {
                $item['items']        = Db::name('shop_stock')->alias('shop_stock')
                    ->join('goods_option option', 'option.id = shop_stock.option_id', 'LEFT')
                    ->field(implode(',', $item_field))
                    ->where('order_id', $item['id'])
                    ->select();
                $item['can_recovery'] = GoodsDiscountService::canRecovery($item);
                $item['pay_time']     = date('Y-m-d H:i:s', $item['pay_time']);
                unset($item['order_status']);

                // 金额格式化
                return array_merge($item, moneyFormatAmounts(
                    array_intersect_key($item, array_flip(['total_amount', 'original_amount']))
                ));
            });

        datamsg(200, 'success', $list);
    }

    public function shopStockLog()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $shop_id  = $tokenRes['shop_id'];
        $order_id = input('order_id');

        $order = Db::name('stock_up_order')->where('id', $order_id)->where('shop_id', $shop_id)->find();
        if ($order == null) {
            return api_throw('订单不存在');
        }

        $field = [
            'log.created_at',
            'log.num',
            'log.source',
            'log.after',
            'IFNULL(option.title, "' . GoodsDiscountService::getOptionDefaultName() . '") as title',
        ];

        $list = Db::name('shop_stock_log')->alias('log')
            ->join('goods_option option', 'option.id = log.option_id', 'LEFT')
            ->field(implode(',', $field))
            ->where('order_id', $order_id)
            ->order('log.id desc')->paginate(20)
            ->each(function ($item) {
                $item['source'] = lang($item['source']);
                return $item;
            });
        datamsg(200, 'success', $list);
    }

    public function recovery()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $shop_id  = $tokenRes['shop_id'];
        $order_id = input('order_id');

        $order = Db::name('stock_up_order')->where('id', $order_id)->where('shop_id', $shop_id)->find();
        if ($order == null) {
            datamsg(400, '订单不存在');
        }


        $stock  = Db::name('shop_stock')->where('order_id', $order_id)->select();
        $amount = 0;
        foreach ($stock as $item) {
            $amount += $item['stock'] * $item['price'];
        }
        if ($amount <= 0) {
            datamsg(400, '没有可回收库存');
        }
        if (GoodsDiscountService::canRecovery($order) == false) {
            datamsg(400, '当前订单无法回收');
        }

        $amount = $amount * $order['recovery_rate'] / 100;

        $shopWalletService = new ShopWalletService();
        try {
            Db::startTrans();
            GoodsDiscountService::recovery($stock, $order['id']);

            $shopWalletService->incBalance($amount, $shop_id, 'stock_up_order', $order['id']);

            Db::commit();
            return datamsg(200, 'success');
        } catch (Exception $exception) {
            Db::rollback();
            log::info($exception->getTraceAsString());
            datamsg(400, '操作失败');
        }
    }

    public function getGoodsDiscount()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $shop_id = $tokenRes['shop_id'];

        $order_id = input('order_id');

        $order = Db::name('stock_up_order')->where('id', $order_id)->where('shop_id', $shop_id)->find();
        if ($order == null) {
            return api_throw('订单不存在');
        }
        $goods_discount = GoodsDiscountService::getGoodsDiscountByGoodsId($order['goods_id']);
        datamsg(200, 'success', $goods_discount);
    }

    public function getOrderInfo()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $shop_id = $tokenRes['shop_id'];

        $order_id = input('order_id');

        $order = Db::name('stock_up_order')
            ->field('id,recovery_rate,pay_time,order_no,total_amount')
            ->where('id', $order_id)->where('shop_id', $shop_id)->find();
        if ($order == null) {
            return api_throw('订单不存在');
        }
        $amount     = 0;
        $shop_stock = Db::name('shop_stock')->where('order_id', $order_id)->select();
        foreach ($shop_stock as $item) {
            $order['stock'] += $item['stock'];
            $amount         += $item['stock'] * $item['price'];
        }
        $order['recovery_amount'] = $amount * $order['recovery_rate'] / 100;

        // 金额格式化
        $order = array_merge($order, moneyFormatAmounts(
            array_intersect_key($order, array_flip(['total_amount', 'recovery_amount']))
        ));

        datamsg(200, 'success', $order);
    }

    public function goodsStockUp()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $sku       = [];
        $goods_id  = input('goods_id');
        $lang_code = input('lang_code', 'vnm');

        $goods   = Db::name('goods')->where('id', $goods_id)->find();
        $options = Db::name('goods_option')->where('goods_id', $goods_id)->select();
        if (count($options) == 0) {
            $sku[] = [
                'title'     => GoodsDiscountService::getOptionDefaultName(),
                'price'     => $goods['shop_price'],
                'quantity'  => 0,
                'option_id' => 0,
                'max_stock' => $goods['total'],
            ];
        } else {
            foreach ($options as $option) {
                $sku[] = [
                    'title'     => $option['title'],
                    'price'     => $option['shop_price'],
                    'quantity'  => 0,
                    'option_id' => $option['id'],
                    'max_stock' => $option['stock'],
                ];
            }
        }

        $discount       = GoodsDiscountService::getGoodsDiscountByGoodsId($goods_id);
        $goods_discount = Db::name('goods_discount')->where('goods_id', $goods_id)->find();

        $discount['recovery_rate'] = $goods_discount['recovery_rate'];

        $goods_list[] = [
            'goods_name' => getGoodsLangName($goods_id, $lang_code),
            'sku'        => $sku,
            'discount'   => $discount,
            'goods_id'   => $goods_id,
            'tax_rate'   => $goods['tax_rate'],
        ];

        datamsg(200, 'success', [
            'goods_list'     => $goods_list,
            'total_amount'   => 0,
            'total_quantity' => 0,
            'recovery_time'  => GoodsDiscountService::getRecoveryTimeConfig()
        ]);
    }
}