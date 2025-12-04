<?php

namespace app\common\controller;

use app\Service\GoodsDiscountService;
use app\Service\Notification\NotificationService;
use app\Service\OrderPayService;
use app\Service\PayForNinePayService;
use app\Service\PaymentService;
use GuzzleHttp\Client;
use think\Controller;
use think\Db;
use think\Exception;
use think\Log;

class Pay extends controller
{

    protected $tokenKey = 'So8SEb3PMJxWphCpC3vDXDFkhEt4qf';

    protected $checksumKey = 'w1ZjRh186lcQ2pvfGLbdYExsTOb2d4';
//    protected $tokenKey    = 'Mo6YWedFYJlf6Xg3jGGSKjNenfeeVf';
//    protected $checksumKey = 'CqdjB0T68hOK0Zuk8iKK4DdhBIdii0';
    protected $encryptKey = 'MIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQCdLUJCGe+3HBOI3O2dRppTiV0EFVST0gaYKslCcbnq7vS6g3hmL9XsYdy2TdPdN8v7whlqtOdssFO2d6BUdyGd80A6CBllC0M1bEtr3EBN/HAeTNtxZ0OHcl/a4EZeYnB10H4o/O4rbR21W8DWR2zcS/FOEeGVzkjr35Mx7sSfZQIDAQAB';

    public function createPay($order_no, $amount, $user_id, $returnUrl = 'https://admin.muamau.com/common/pay/notify')
    {
        $data              = [
            'orderCode'        => $order_no,//订单号
            'customMerchantId' => (string)$user_id,//用户ID
            'amount'           => $amount,//金额
            'currency'         => 'VND',
            'orderDescription' => 'Muamau Shopping Payment',
            'totalItem'        => 1,
            'returnUrl'        => $returnUrl,
            'cancelUrl'        => 'https://www.muamau.com/my?name=MyOrder',
            'buyerName'        => 'Jay',
            'buyerEmail'       => 'jay2flqoo2999@gmail.com',
            'buyerPhone'       => '8938981092',
            'buyerAddress'     => 'Non',
            'buyerCity'        => 'Hồ Chí Minh',
            'buyerCountry'     => 'Việt Nam',
            'tokenKey'         => $this->tokenKey,
            'checkoutType'     => 4,
            'allowDomestic'    => true,
            'language'         => 'vi',
        ];
        $sign              = $this->generateSignature($data);
        $data['signature'] = $sign;

        $client = new Client();
        $res    = $client->request('POST', 'https://alepay-v3.nganluong.vn/api/v3/checkout/request-payment',
            [
                'headers' => ['Content-Type' => 'application/json'],
                'json'    => $data,
            ])->getBody()->getContents();
        $res    = json_decode($res, true);
        return $res;
    }

    //支付回调
    public function notify()
    {
        $res = file_get_contents("php://input");
        $res = json_decode($res, true);


        if (!empty($res['transactionInfo']) && $res['transactionInfo']['status'] == '000') {
            $info         = $res['transactionInfo'];//回调数据
            $order_number = $info['orderCode'];
            if (strpos($order_number, 'Z') !== false) {
                $order_info = Db::name('order_zong')->where(['state' => 0, 'order_number' => $order_number])->find();
                if (!empty($order_info)) {
                    // 启动事务
                    Db::startTrans();
                    try {
                        //更改订单状态
                        Db::name('order_zong')->where('id', $order_info['id'])->update([
                            'state'    => 1,
                            'pay_time' => time(),
                        ]);
                        //商家最晚发货时间
                        $send_out = Db::name('order_timeout')->where('id', 1)->value('shop_send_timeout');
                        if (empty($send_out)) {
                            $send_out = 72;
                        }
                        Db::name('order')->where(['user_id' => $order_info['user_id'], 'zong_id' => $order_info['id']])->update([
                            'state'    => 1,
                            'pay_time' => time(),
                            'send_out' => time() + ($send_out * 3600),
                        ]);

                        $order_id   = Db::name('order')->where('zong_id', $order_info['id'])->value('id');
                        $goods_info = Db::name('order_goods')->where('order_id', $order_id)->find();
                        //增加商品销量
                        Db::name('goods_shop')
                            ->where('id', $goods_info['goods_shop_id'])
                            ->setInc('sale', $goods_info['goods_num']);
                        Db::name('goods')
                            ->where('id', $goods_info['goods_id'])
                            ->setInc('sale_num', $goods_info['goods_num']);

                        // 提交事务
                        Db::commit();

                        try {
                            // 发送邮件 会有多个子订单
                            // 获取 order 信息
                            $email       = Db::name('member')->where('id', (int)$order_info['user_id'])->value('email');
                            $orders      = Db::name('order')->where('zong_id', $order_info['id'])->select();
                            $order_goods = Db::name('order_goods')
                                ->whereIn('order_id', array_column($orders, 'id'))
                                ->column('goods_name, goods_num, price', 'order_id');
                            foreach ($orders as $order) {
                                // 获取订单商品
                                send_email_order(
                                    $email,
                                    json_encode([
                                        'ordernumber'   => $order['ordernumber'],
                                        'create_date'   => date('d.m.Y'),
                                        'memberName'    => $order['contacts'],
                                        'phoneCode'     => '84', // 订单中没有保存 phoneCode
                                        'phoneNumber'   => $order['telephone'],
                                        'address'       => $order['address'] . ',' . $order['area'] . ',' . $order['city'] . ',' . $order['province'] . ',' . $order['country'],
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
                            Log::error("邮件发送失败，总订单号：, error：{$e->getMessage()}");
                        }

                        echo 'ok';
                    } catch (\Exception $e) {
                        // 回滚事务
                        Db::rollback();
                    }
                }
            } elseif (strpos($order_number, 'SC') !== false) {
                $order_info = Db::name('user_recharge')->where(['state' => 0, 'order_number' => $order_number])->find();
                if (!empty($order_info)) {
                    // 启动事务
                    Db::startTrans();
                    try {
                        //更改订单状态
                        Db::name('user_recharge')->where('id', $order_info['id'])->update([
                            'status'   => 1,
                            'pay_time' => time(),
                        ]);
                        //更新采购平台账户余额
                        $user_info                 = Db::name('user')->where('id', $order_info['uid'])->find();
                        $detailData['uid']         = $user_info['id'];
                        $detailData['amount']      = $order_info['total_price'];//变更金额
                        $detailData['old_balance'] = $user_info['balance'];//原余额
                        $detailData['type']        = 4;//1:普通支付;2:退款;3:线下充值;4:线上充值;5:提现;6:后台;7:采购支付;
                        $detailData['table']       = 'user_recharge';//变更来源
                        $detailData['table_id']    = $order_info['id'];//变更来源
                        $detailData['create_time'] = time();
                        $detailData['new_balance'] = $user_info['balance'] + $order_info['total_price'];//新余额
                        $detailData['status']      = 1;//状态:1:收入;2:支出;
                        //更改用户余额
                        Db::name('user')->where('id', $user_info['id'])->update(['balance' => $detailData['new_balance']]);
                        //增加余额变更记录
                        $detailId = Db::name('user_balance')->insertGetId($detailData);
                        // 提交事务
                        Db::commit();
                    } catch (Exception $e) {
                        // 回滚事务
                        Db::rollback();
                    }
                }
            }
        }
    }

    public function generateSignature($params)
    {
        ksort($params);
        $stringToBeSigned = "";
        $i                = 0;
        foreach ($params as $k => $v) {
            if (is_bool($v))
                $v = $v ? 'true' : 'false';
            if ($i == 0) {
                $stringToBeSigned .= "$k" . "=" . "$v";
            } else {
                $stringToBeSigned .= "&" . "$k" . "=" . "$v";
            }
            $i++;
        }
        $signature = hash_hmac('sha256', $stringToBeSigned, $this->checksumKey);
        return $signature;
    }

    public function payNotifyByNinePay()
    {
        $result   = input('post.result');
        $checksum = input('post.checksum');


        $hashChecksum = strtoupper(hash('sha256', $result . PayForNinePayService::KEY_CHECKSUM));
        if ($hashChecksum != $checksum) {
            echo 'Dữ liệu không hợp lệ';
            die;
        }
        $result = PayForNinePayService::urlsafeB64Decode($result);
        if (!isset($result['invoice_no'])) {
            Log::info('支付回调失败');
            $this->returnSuccess();
        }
        if ($result['status'] != 5) {
            die;
        }
        $order_number    = $result['invoice_no'];
        $orderPayService = new OrderPayService();

        $payment_log = Db::name('payment_log')->where(['order_no' => $order_number])->find();
        if ($payment_log == null) {
            Log::info('未找到支付记录: ' . $order_number);
            $this->returnSuccess();
        }
        Db::name('payment_log')->where('id', $payment_log['id'])->update(['trade_no' => $result['payment_no']]);
        if ($payment_log['status'] == PaymentService::STATUS_PAID) {
            Log::info('订单已支付: ' . $order_number);
            $this->returnSuccess();
        }

        //处理订单逻辑

        if ($payment_log['order_type'] == 'order_zong') {
            $orderPayService->handleOrderZong($payment_log['order_id'], $result);
        } else if ($payment_log['order_type'] == 'stock_up_order') {
            $order                = Db::name('stock_up_order')->where(['id' => $payment_log['order_id']])->find();
            $goodsDiscountService = new GoodsDiscountService();
            //更新订单状态
            $goodsDiscountService->updateOrderStatus($payment_log['order_id'], 2);
            //增加商家库存
            $sku = json_decode($order['stock_info'], true);
            $goodsDiscountService->storeShopStock($sku, $payment_log['order_id'], $order['shop_id'], $order['goods_id']);
        } else if ($payment_log['order_type'] == 'recharge') {
            $orderPayService->handleRechargeOrder($payment_log['order_id'], $result);
        } else if ($payment_log['order_type'] == 'stock_up_order_set') {

            $order_list           = Db::name('stock_up_order')->where(['order_set_id' => $payment_log['order_id']])->select();
            $goodsDiscountService = new GoodsDiscountService();

            foreach ($order_list as $order){
                //更新订单状态
                $goodsDiscountService->updateOrderStatus($order['id'], 2);
                //增加商家库存
                $sku = json_decode($order['stock_info'], true);
                $goodsDiscountService->storeShopStock($sku, $order['id'], $order['shop_id'], $order['goods_id']);
            }
        }

        PaymentService::paySuccess($payment_log['id'], time());

        $this->returnSuccess();
    }

    public function payNotifyByGPay()
    {
        Log::info(input('post.'), 'payNotifyByGPay');
        $result = input('post.');

        if (!isset($result['status']) || $result['status'] != 'ORDER_SUCCESS') {
            return api_throw();
        }

        $order_number    = $result['merchant_order_id'];
        $payment_log = Db::name('payment_log')->where(['order_no' => $order_number])->find();
        $orderPayService = new OrderPayService();
        if ($payment_log == null) {
            Log::info('未找到支付记录: ' . $order_number);
            $this->returnSuccess();
        }
        if ($payment_log['status'] == PaymentService::STATUS_PAID) {
            Log::info('订单已支付: ' . $order_number);
            $this->returnSuccess();
        }
        if ($payment_log['order_type'] == 'order_purchase'){
            $res = $orderPayService->handleOrderPurchase($payment_log['order_id'], $result);
        }  else if ($payment_log['order_type'] == 'stock_up_order') {  //囤货
            $res = $orderPayService->handleStockUpOrder($payment_log['order_id']);
        } else if ($payment_log['order_type'] == 'user_order') {  //bbcb购买
            $res = $orderPayService->handleUserOrder($payment_log['order_id']);
        } else if ($payment_log['order_type'] == 'user_recharge') {  // 充值
            $res =$orderPayService->handleRechargeOrder($payment_log['order_id']);
        } else if ($payment_log['order_type'] == 'stock_up_order_set') {  // 移动端囤货
            $res =$orderPayService->handleStockUpOrderSet($payment_log['order_id']);
        }
        if ($res == true) {
            PaymentService::paySuccess($payment_log['id'], time());
            $this->returnSuccess();
        } else {
            echo 'fail';
            die;
        }


        $orderPayService = new OrderPayService();
        if ($result['embed_data'] == 'shopping') {
            $orderPayService->handleOrderZong($order_number, $result, false);
        }
//        elseif (strpos($order_number, 'SC') !== false) {
//            $orderPayService->handleRechargeOrder($order_number, $result);
//        }
        return api_return();
    }

    public function returnSuccess()
    {
        echo 'success';
        die;
    }
}
