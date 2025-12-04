<?php

namespace app\admin\controller;

use app\admin\controller\Common;
use app\Service\AfterSaleService;
use app\Service\ExportService;
use app\Service\LockService;
use app\Service\MailService;
use app\Service\OrderPayService;
use app\Service\OrderService;
use think\Db;
use think\Log;

class AfterSale extends Common
{

    public function lst()
    {
        $filter  = input('filter/d', 10, fn($val) => in_array($val, [1, 2, 3, 4, 5, 6, 7, 8, 10]) ? (int)$val : 10);
        $keyword = input('keyword/s', '', fn($val) => trim($val));
        $type    = input('type/d', 0);
        $start   = input('start/s', '');
        $end     = input('end/s', '');

        $where = [];
        if ($filter == 8) {
            $where['a.goods_type'] = ['=', 2];
        } else if ($filter < 10) {
            $where['a.status'] = ['=', $filter];
        }

        if ($keyword !== '') {
            $where['a.as_order_no'] = ['like', "%{$keyword}%"];
        }

        if ($type !== 0) {
            $where['a.type'] = ['=', $type];
        }

        if ($start !== '') {
            $where['a.created_at'][] = ['>=', $start];
        }

        if ($end !== '') {
            $where['a.created_at'][] = ['<', $end];
        }

        $field = [
            'a.*',
            'b.user_name',
            'b.phone',
            'order.ordernumber',
        ];
        $list  = Db::name('order_after_sale')->alias('a')
            ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
            ->join('sp_order order', 'a.order_id = order.id', 'LEFT')
            ->field(implode(',', $field))
            ->where($where)
            ->order('a.id desc')
            ->paginate(25, false, ['query' => request()->param()])
            ->each(function ($item) {
                $item['type_name']   = AfterSaleService::TYPE[$item['type']];
                $item['status_name'] = AfterSaleService::getStatusName($item['status']);
                return $item;
            });

        $this->assign('filter', $filter);
        $this->assign('pnum', input('page/d', 1));
        $this->assign('page', $list->render());// 赋值分页输出
        $this->assign('list', $list);          // 赋值数据集
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }

    //退换申请详情
    public function info()
    {
        if (input('id')) {
            $id        = input('id');
            $afterSale = Db::name('order_after_sale')->alias('a')
                ->field('a.*,b.user_name,b.phone')
                ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
                ->where('a.id', $id)
                ->find();
            if ($afterSale) {
                $afterSale['images'] = json_decode($afterSale['images'], true);

                $tuiwulius = Db::name('tui_wuliu')->where('after_sale_id', $afterSale['id'])->find();

                $order_goods  = Db::name('order_goods')->where('order_id', $afterSale['order_id'])->where('goods_id', $afterSale['goods_id'])->find();
                $OrderService = new  OrderService();
                $order_goods  = $OrderService->thumbUrlRow($order_goods);

                $orders = Db::name('order')->alias('a')
                    ->field('a.*,b.user_name,b.phone')
                    ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
                    ->where('a.id', $afterSale['order_id'])
                    ->find();


                $orders['user_name']      = mb_substr($orders['user_name'], 0, 1) . '***' . mb_substr($orders['user_name'], -1);
                $orders['phone']          = mb_substr($orders['phone'], 0, 1) . '******' . mb_substr($orders['phone'], -1);
                $afterSale['user_name']   = mb_substr($afterSale['user_name'], 0, 1) . '***' . mb_substr($afterSale['user_name'], -1);
                $afterSale['phone']       = mb_substr($afterSale['phone'], 0, 1) . '******' . mb_substr($afterSale['phone'], -1);
                $afterSale['status_name'] = AfterSaleService::getStatusName($afterSale['status']);
                //$afterSale['refund_amount']     = number_format($afterSale['refund_amount']);
                $afterSale['is_admin_operable'] = AfterSaleService::isAdminOperable($afterSale);


                $afterSaleService = new AfterSaleService();
                $order_purchase   = Db::name('order_purchase')->where('order_id', $afterSale['order_id'])->find();
                $stock_log        = $afterSaleService->getAfterSaleShopStockLog($order_purchase['id'], $afterSale['goods_quantity']);

                $afterSale['total_price'] = $afterSaleService->getSellerRefundAmount($afterSale['shop_id'], $afterSale['order_id'], $afterSale['id'], $afterSale['goods_quantity'], $afterSale['is_refund_fee']);


                $this->assign('afterSale', $afterSale);
                $this->assign('tuiwulius', $tuiwulius);
                $this->assign('order_goods', $order_goods);
                $this->assign('orders', $orders);
                $this->assign('stock_log', $stock_log);
                $this->assign('order_purchase', $order_purchase);
                return $this->fetch();
            }
        }
        abort(404);
    }

    public function export()
    {
        $data      = input('post.');
        $admin_id  = session('admin_id');
        $file_name = 'after_sales_' . date('YmdHis') . '.csv';
        ExportService::checkTimeDifference($data);
        ExportService::createTask('exportThApply', $admin_id, $file_name, $data);
        return json(['status' => 1, 'mess' => '操作成功']);
    }

    public function refund()
    {
        $admin_id       = session('admin_id');
        $after_sale_id  = input('post.id');
        $goods_quantity = input('post.goods_quantity');
        $is_refund_fee  = input('post.is_refund_fee');
        $afterSale      = Db::name('order_after_sale')->where('id', $after_sale_id)->find();


        if ($afterSale == null) {
            api_throw('缺少退换申请信息，操作失败');
        }
        AfterSaleService::isAdminOperable($afterSale);

        $afterSaleService = new AfterSaleService();
        $status           = AfterSaleService::STATUS_COMPLETED;

        $order = Db::name('order')->where('id', $afterSale['order_id'])->find();

        try {
            Db::startTrans();
            //判断是否有修改退款金额
            $afterSale = $afterSaleService->checkRefundAmountModify($afterSale, $goods_quantity, $is_refund_fee);

            //退款到用户余额
            $afterSaleService->refundToUserBalance($order, $afterSale['user_id'], $afterSale['refund_amount'], $after_sale_id);

            $order_purchase = Db::name('order_purchase')->where('order_id', $afterSale['order_id'])->find();
            if ($order_purchase != null) {
                //退款给商家
                $afterSaleService->handleSellerWalletRefund($afterSale['shop_id'], $afterSale['order_id'], $after_sale_id);
            }

            //更新状态
            $afterSaleService->updateAfterSaleAndOrderStatus($afterSale, $status);

            //添加操作记录
            $afterSaleService->addAfterSaleLog($afterSale, 'admin', $admin_id, $status);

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

    public function getRefundAmount()
    {
        $id             = input('post.id');
        $goods_quantity = input('post.goods_quantity', 1);
        $is_refund_fee  = input('post.is_refund_fee', 1);

        $order_id = Db::name('order_after_sale')->where('id', $id)->value('order_id');
        $order    = Db::name('order')
            ->where('id', $order_id)
            ->find();
        if (!$order) {
            datamsg(400, '未找到相关订单信息');
        }
        $afterSaleService = new AfterSaleService();
        $refund_amount    = $afterSaleService->getRefundAmount($order, $goods_quantity, $is_refund_fee);
        $refund_amount    = number_format($refund_amount);
        return api_return($refund_amount);
    }

    public function getLogs()
    {
        $list = Db::name('order_after_sale_log')->where('after_sale_id', input('post.id'))
            ->order('id desc')
            ->select();
        foreach ($list as &$log) {
            $log['images'] = json_decode($log['images'], true);
            if (strpos($log['details'], ': ') !== false) {
                $details        = explode(': ', $log['details']);
                $log['details'] = lang($details[0]) . ': ' . $details[1];
            } else {
                $log['details'] = lang($log['details']);
            }
        }
        return api_return($list);
    }

    public function sellerRefund()
    {
        $admin_id       = session('admin_id');
        $after_sale_id  = input('post.id');
        $goods_quantity = input('post.goods_quantity');
        $is_refund_fee  = input('post.is_refund_fee');
        $lock_key       = "after_sale:refund:{$admin_id}:{$after_sale_id}";
        LockService::checkLock($lock_key, 3);
        $afterSale = Db::name('order_after_sale')->where('id', $after_sale_id)->find();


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

        $shop_id          = $afterSale['shop_id'];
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

    public function sellerAgree()
    {
        $admin_id      = session('admin_id');
        $after_sale_id = input('post.id');
        $refund_type   = input('post.refund_type');
        $lock_key      = "after_sale:agree:{$admin_id}:{$after_sale_id}";
        LockService::checkLock($lock_key, 3);
        Db::name('order_after_sale')->where('id', $after_sale_id)->update(['type' => $refund_type]);

        $afterSale      = Db::name('order_after_sale')->where('id', $after_sale_id)->find();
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

        $shop_id          = $afterSale['shop_id'];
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

            Db::commit();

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

    public function sellerReject()
    {
        $admin_id      = session('admin_id');
        $after_sale_id = input('post.id');
        $lock_key      = "after_sale:reject:{$admin_id}:{$after_sale_id}";
        LockService::checkLock($lock_key, 3);
        $images    = [];
        $afterSale = Db::name('order_after_sale')->where('id', $after_sale_id)->find();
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

        $shop_id          = $afterSale['shop_id'];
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
}
