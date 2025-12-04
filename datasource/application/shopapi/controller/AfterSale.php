<?php

namespace app\shopapi\controller;

use app\Service\AfterSaleService;
use app\Service\LockService;
use app\Service\MailService;
use app\Service\OrderPayService;
use app\Service\OrderService;
use think\Db;
use think\Log;
use function app\internal\moneyCurrency;
use function app\internal\moneyFormatAmount;
use function app\internal\moneyFormatAmounts;

class AfterSale extends Common
{
    public function list()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $shop_id = $tokenRes['shop_id'];
        $size    = input('param.size', 10);
        $page    = input('param.page', 1);
        if (!is_numeric($size)) {
            datamsg(400, '长度类型错误');
        }

        $filter = input('post.filter');
        if ($filter !== "0") {
            if (!$filter || !in_array($filter, [1, 2, 3, 4])) {
                $filter = 1;
            }
        }
        $where = [];

        //搜索
        $where_search = [];
        if (input('post.search')) {
            $where_search = ['order_after_sale.as_order_no' => input('post.search')];
        }

        switch ($filter) {
            //处理中
            case 1:
                $where = ['order_after_sale.status' => ['in', [1, 2, 5]]];
                break;
            //已拒绝
            case 2:
                $where = ['order_after_sale.status' => 3];
                break;
            //已撤销
            case 3:
                $where = ['order_after_sale.status' => 7];
                break;
            //已完成
            case 4:
                $where = ['order_after_sale.status' => 6];
                break;
        }

        if (input('post.goods_type') != null) {
            $where['order_after_sale.goods_type'] = input('post.goods_type');
        }


        $field        = [
            'order_after_sale.id',
            'order_after_sale.as_order_no',
            'order_after_sale.refund_amount',
            'order_goods.goods_name',
            'order_goods.thumb_url',
            'order_goods.goods_attr_str',
            'order_goods.price',
            'order_goods.goods_num',
            'order_after_sale.type',
            'order_after_sale.status',
            'order_after_sale.goods_quantity',
            'order_after_sale.is_refund_fee',
            'order_goods.goods_attr_id'
        ];
        $OrderService = new  OrderService();
        $data         = Db::name('order_after_sale')->alias('order_after_sale')
            ->join('order_goods order_goods', 'order_after_sale.order_id = order_goods.order_id and order_after_sale.goods_id = order_goods.goods_id')
            ->field(implode(',', $field))
            ->where(['order_after_sale.shop_id' => $shop_id])
            ->where($where)
            ->where($where_search)
            ->order('id', 'desc')
            ->paginate(['list_rows' => $size, 'page' => $page])
            ->each(function ($item) use ($OrderService) {
                $item['refund_amount'] = $item['refund_amount'];
                $item                  = $OrderService->thumbUrlRow($item);
                return $item;
            });
        datamsg(200, '获取订单信息成功', set_lang($data));
    }

    //退换申请详情
    public function info()
    {
        $OrderService = new  OrderService();
        $tokenRes     = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $shop_id   = $tokenRes['shop_id'];
        $id        = input('post.id');
        $afterSale = Db::name('order_after_sale')
            ->where('id', $id)
            ->where('shop_id', $shop_id)
            ->find();
        if ($afterSale == null) {
            datamsg(400, '找不到相关订单');
        }

        $afterSale['images'] = json_decode($afterSale['images'], true);
        $logs                = Db::name('order_after_sale_log')
            ->where('after_sale_id', $id)
            ->order('id desc')
            ->select();
        foreach ($logs as &$log) {
            $log['images'] = json_decode($log['images'], true);
            if (strpos($log['details'], ': ') !== false) {
                $details        = explode(': ', $log['details']);
                $log['details'] = lang($details[0]) . ': ' . $details[1];
            } else {
                $log['details'] = lang($log['details']);
            }
        }
        $goods = Db::name('order_goods')
            ->field('goods_name,thumb_url,goods_attr_str,price,goods_num,goods_attr_id')
            ->where('order_id', $afterSale['order_id'])
            ->where('goods_id', $afterSale['goods_id'])
            ->find();

        $goods['thumb_url'] = url_format($goods['thumb_url']);
        // 金额格式化
        $goods['price_format']    = moneyFormatAmount($goods['price']);

        $afterSale['logs']  = $logs;
        $afterSale['goods'] = $goods;

        $afterSale['apply_status_label'] = lang(AfterSaleService::getStatusName($afterSale['status']));


        $afterSale['show_log']       = false;
        $afterSale['shop_stock_log'] = [];
        $afterSale['total_price']    = 0;
        if (in_array($afterSale['status'], [6])) {
            $afterSale['show_log'] = true;
            $order_purchase        = Db::name('order_purchase')
                ->where('order_id', $afterSale['order_id'])
                ->find();
            if ($order_purchase != null) {
                $afterSaleService = new AfterSaleService();

                $afterSale['total_price'] = $afterSaleService->getSellerRefundAmount($afterSale['shop_id'], $afterSale['order_id'], $afterSale['id'], $afterSale['goods_quantity'], $afterSale['is_refund_fee']);;
//                $shop_stock_log           = Db::name('shop_stock_log')
//                    ->where('purchase_id', $order_purchase['id'])
//                    ->select();
//                foreach ($shop_stock_log as &$item) {
//                    $item['sku'] = Db::name('goods_option')->where('id', $item['option_id'])->value('title');
//                    if ($item['sku'] == null) {
//                        $item['sku'] = lang('默认');
//                    }
//                }
                $stock_log                   = $afterSaleService->getAfterSaleShopStockLog($order_purchase['id'], $afterSale['goods_quantity']);
                $afterSale['shop_stock_log'] = $stock_log;
            }
        }

        // 金额格式化
        $afterSale = array_merge($afterSale, moneyFormatAmounts(
            array_intersect_key($afterSale, array_flip(['total_price', 'refund_amount']))
        ));

        return api_return($afterSale);
    }

    public function agree()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $lock_key = "after_sale:agree:{$tokenRes['shop_id']}:" . input('post.id');
        LockService::checkLock($lock_key, 6);

        $shop_id        = $tokenRes['shop_id'];
        $after_sale_id  = input('post.id');
        $afterSale      = Db::name('order_after_sale')->where('shop_id', $shop_id)->where('id', $after_sale_id)->find();
        $goods_quantity = input('post.goods_quantity');
        $is_refund_fee  = input('post.is_refund_fee');


        if ($afterSale == null) {
            api_throw('缺少退换申请信息，操作失败');
        }
        if ($afterSale['status'] != AfterSaleService::STATUS_PENDING) {
            api_throw('当前申请状态不允许此操作');
        }
        //商家只能操作自营订单
        $order = Db::name('order')->where('id', $afterSale['order_id'])->find();
        if ($order == null || $order['supplier_id'] == 0) {
            api_throw('订单信息错误，操作失败');
        }


        $afterSaleService = new AfterSaleService();
        $status           = AfterSaleService::STATUS_APPROVED;
        try {
            Db::startTrans();
            //判断是否有修改退款金额
            $afterSale = $afterSaleService->checkRefundAmountModify($afterSale, $goods_quantity, $is_refund_fee);

            //如果为仅退款，直接完成退款操作
            if ($afterSale['type'] == AfterSaleService::TYPE_REFUND_ONLY) {
                $status = AfterSaleService::STATUS_COMPLETED;
                //退款到用户余额
                $afterSaleService->refundToUserBalance($order, $afterSale['user_id'], $afterSale['refund_amount'], $after_sale_id);

                //cod订单退款后商家扣除余额
                if ($order['zf_type'] == OrderPayService::PAY_TYPE_COD) {
                    $afterSaleService->decAmountForCODReturn($shop_id, $afterSale['id']);
                }
                //发送邮件给用户
                MailService::userSaleAfter($afterSale, $order['ordernumber'], $status);
            }
            //更新状态
            $afterSaleService->updateAfterSaleAndOrderStatus($afterSale, $status);

            //添加操作记录
            $afterSaleService->addAfterSaleLog($afterSale, 'seller', $shop_id, $status);

            //发送通知
            $afterSaleService->sendAfterSaleAppNotice($afterSale, $status);
            $afterSaleService->sendAfterSaleAppNoticeToSeller($afterSale, $status);

            Db::commit();
            return api_return();
        } catch (\Exception $e) {
            Db::rollback();
            Log::error('商家售后操作失败，原因：' . $e->getMessage());
            api_throw('操作失败');
        }
    }

    public function reject()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $shop_id       = $tokenRes['shop_id'];
        $after_sale_id = input('post.id');
        $images        = [];
        $afterSale     = Db::name('order_after_sale')->where('shop_id', $shop_id)->where('id', $after_sale_id)->find();
        if (input('post.refuse_image') != '') {
            $images = explode(',', input('post.refuse_image', ''));
        }

        if ($afterSale == null) {
            api_throw('缺少退换申请信息，操作失败');
        }
        if ($afterSale['status'] != AfterSaleService::STATUS_PENDING && $afterSale['status'] != AfterSaleService::STATUS_SHIPPED) {
            api_throw('当前申请状态不允许此操作');
        }
        // 处理拒绝申请
        $reason = input('post.refuse_reason');
        if ($reason == null) {
            return json(['status' => 0, 'mess' => '请填写拒绝原因']);
        }


        $afterSaleService = new AfterSaleService();
        $status           = AfterSaleService::STATUS_REJECTED;

        try {
            Db::startTrans();

            //更新状态
            $afterSaleService->updateAfterSaleAndOrderStatus($afterSale, $status);
            //添加操作记录
            $afterSaleService->addAfterSaleLog($afterSale, 'seller', $shop_id, $status, $images, [
                'reason' => $reason,
            ]);

            Db::commit();

            //发送邮件给用户
            $order = Db::name('order')->where('id', $afterSale['order_id'])->find();
            MailService::userSaleAfter($afterSale, $order['ordernumber'], $status, $reason);

            //发送通知
            $afterSaleService->sendAfterSaleAppNotice($afterSale, $status);
            $afterSaleService->sendAfterSaleAppNoticeToSeller($afterSale, $status);

            return api_return();
        } catch (\Exception $e) {
            Db::rollback();
            Log::error('商家售后操作失败，原因：' . $e->getMessage());
            api_throw('操作失败');
        }
    }

    public function refund()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $shop_id        = $tokenRes['shop_id'];
        $after_sale_id  = input('post.id');
        $goods_quantity = input('post.goods_quantity');
        $is_refund_fee  = input('post.is_refund_fee');
        $afterSale      = Db::name('order_after_sale')->where('shop_id', $shop_id)->where('id', $after_sale_id)->find();


        if ($afterSale == null) {
            api_throw('缺少退换申请信息，操作失败');
        }
        if ($afterSale['status'] != AfterSaleService::STATUS_APPROVED && $afterSale['status'] != AfterSaleService::STATUS_SHIPPED) {
            api_throw('当前申请状态不允许此操作');
        }
        //商家只能操作自营订单
        $order = Db::name('order')->where('id', $afterSale['order_id'])->find();
        if ($order == null || $order['supplier_id'] == 0) {
            api_throw('订单信息错误，操作失败');
        }

        $afterSaleService = new AfterSaleService();
        $status           = AfterSaleService::STATUS_COMPLETED;

        try {
            Db::startTrans();
            //判断是否有修改退款金额
            $afterSale = $afterSaleService->checkRefundAmountModify($afterSale, $goods_quantity, $is_refund_fee);

            //退款到用户余额
            $afterSaleService->refundToUserBalance($order, $afterSale['user_id'], $afterSale['refund_amount'], $after_sale_id);

            //更新状态
            $afterSaleService->updateAfterSaleAndOrderStatus($afterSale, $status);

            //cod订单退款后商家扣除余额
            if ($order['zf_type'] == OrderPayService::PAY_TYPE_COD) {
                $afterSaleService->decAmountForCODReturn($shop_id, $afterSale['id']);
            }

            //添加操作记录
            $afterSaleService->addAfterSaleLog($afterSale, 'seller', $shop_id, $status);

            Db::commit();

            //发送邮件给用户
            MailService::userSaleAfter($afterSale, $order['ordernumber'], $status);

            //发送通知
            $afterSaleService->sendAfterSaleAppNotice($afterSale, $status);
            $afterSaleService->sendAfterSaleAppNoticeToSeller($afterSale, $status);

            return api_return();
        } catch (\Exception $e) {
            Db::rollback();
            Log::error('商家售后操作失败，原因：' . $e->getMessage());
            api_throw('操作失败');
        }
    }

    /**
     * 由于 getRefundAmount 直接返回的是 $refund_amount 没办法价 format 新建接口
     * @return void
     */
    public function getRefundAmount2() {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $shop_id        = $tokenRes['shop_id'];
        $id             = input('post.id');
        $goods_quantity = input('post.goods_quantity', 1);
        $is_refund_fee  = input('post.is_refund_fee', 1);

        $order_id = Db::name('order_after_sale')->where(['id' => $id, 'shop_id' => $shop_id])->value('order_id');
        $order    = Db::name('order')
            ->where('id', $order_id)
            ->find();
        if (!$order) {
            datamsg(400, '未找到相关订单信息');
        }
        $afterSaleService = new AfterSaleService();
        $refund_amount    = $afterSaleService->getRefundAmount($order, $goods_quantity, $is_refund_fee);

        return api_return([
            'refund_amount' => $refund_amount,
            // 金额格式化
            'currency'  => moneyCurrency()->symbol(),
            'refund_amount_format' => moneyFormatAmount($refund_amount),
        ]);

        return $res;
    }

    public function getRefundAmount()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $shop_id        = $tokenRes['shop_id'];
        $id             = input('post.id');
        $goods_quantity = input('post.goods_quantity', 1);
        $is_refund_fee  = input('post.is_refund_fee', 1);

        $order_id = Db::name('order_after_sale')->where(['id' => $id, 'shop_id' => $shop_id])->value('order_id');
        $order    = Db::name('order')
            ->where('id', $order_id)
            ->find();
        if (!$order) {
            datamsg(400, '未找到相关订单信息');
        }
        $afterSaleService = new AfterSaleService();
        $refund_amount    = $afterSaleService->getRefundAmount($order, $goods_quantity, $is_refund_fee);
        //$refund_amount    = number_format($refund_amount);
        return api_return($refund_amount);
    }
}
