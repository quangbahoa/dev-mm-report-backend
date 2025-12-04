<?php

namespace app\api\controller;

use app\api\validate\AfterSaleApply as ApplyValidate;
use app\Service\AfterSaleService;
use app\Service\LockService;
use app\Service\Notification\NotificationService;
use app\Service\OrderService;
use app\Service\ThApplyService;
use think\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Log;

class AfterSale extends Common
{
    /**
     * 售后订单列表
     * @param $page，页码
     * @param $filter，类型：1处理中，2已拒绝，3已撤销，4已完成
     * @return void
     * @throws \think\exception\DbException
     */
    public function list()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }
        $size = input('param.size', 10);
        $page = input('param.page', 1);
        if (!is_numeric($size)) {
            datamsg(400, '长度类型错误');
        }

        $filter = input('post.filter');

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
        $field        = [
            'order_after_sale.id',
            'order_after_sale.status',
            'order_after_sale.as_order_no',
            'order_after_sale.order_id',
            'order_after_sale.refund_amount',
            'order_after_sale.created_at',
            'order_goods.goods_shop_id',
            'order_goods.shop_id',
            'order_goods.goods_id',
            'order_goods.goods_name',
            'order_goods.thumb_url',
            'order_goods.goods_attr_str',
            'order_goods.price',
            'order_goods.goods_num',
            'order_after_sale.type',
            'order.total_price',
            'order.freight',
            'shop.shop_name',
            'order_goods.goods_attr_id'
        ];
        $data         = Db::name('order_after_sale')->alias('order_after_sale')
            ->join('order_goods order_goods', 'order_after_sale.order_id = order_goods.order_id and order_after_sale.goods_id = order_goods.goods_id')
            ->join('shops shop', 'shop.id = order_after_sale.shop_id')
            ->join('order order', 'order.id = order_after_sale.order_id')
            ->field(implode(',', $field))
            ->where(['order_after_sale.user_id' => $userId])
            ->where($where)
            ->where($where_search)
            ->order('updated_at', 'desc') // 按更新时间排序
            ->paginate(['list_rows' => $size, 'page' => $page])
            ->each(function ($item) {
                $item['status_name'] = lang(AfterSaleService::getStatusName($item['status']));
                $item['thumb_url']   = url_format($item['thumb_url']);

                return $item;
            });
        datamsg(200, '获取订单信息成功', set_lang($data));
    }

    /**
     * 申请售后提交
     */
    public function apply()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];

        $lock_key = 'after_sale:apply:' . $userId;
        LockService::checkLock($lock_key, 6);

        $validate = new ApplyValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $order_num      = trim(input('post.order_number'));
        $type           = (int)input('post.th_cate');
        $goods_quantity = (int)input('post.goods_quantity') ?: 1;
        $reason_id      = (int)input('post.reason_id');
        $desc           = input('post.th_content') ? trim(input('post.th_content')) : '';
        $images         = trim(input('post.images')) ? explode(',', input('post.images')) : [];
        $is_refund_fee  = (int)input('post.is_refund_fee') ?: 1;
        // 获取订单
        $order = (function () use ($order_num, $userId): \app\api\model\Order {
            $order = \app\api\model\Order::fetchByOrderNumber($order_num);
            if (!$order || $order->user_id !== $userId || !$order->isPaid()) {
                datamsg(400, '找不到相关订单', ['status' => 400], false);
            }

            if ($order->isWaitReceived()) {
                datamsg(400, '请先确认收货，再申请售后', ['status' => 400], false);
            }

            if (!$order->order_goods || !$order->order_goods->isNormal()) {
                datamsg(400, '找不到相关订单', ['status' => 400], false);
            }

            //检测是否可以申请售后
            AfterSaleService::checkIfCanApply($order);

            return $order;
        })();

        //申请原因
        $reason = (function () use ($reason_id) {
            $thmess = \app\api\model\Thmess::fetchByID($reason_id);
            if (!$thmess) {
                datamsg(400, '请选择退换原因', ['status' => 400], false);
            }

            return $thmess->mess;
        })();

        $afterSaleService = new AfterSaleService();
        // 启动事务
        Db::startTrans();
        try {
            //添加售后申请
            $afterSale = $afterSaleService->applyAfterSale([
                'reason'         => $reason,
                'desc'           => $desc,
                'type'           => $type,
                'images'         => json_encode($images, JSON_UNESCAPED_UNICODE),
                'goods_quantity' => $goods_quantity,
                'is_refund_fee'  => $is_refund_fee,
            ], $order);
            //是否自动退款
            $autoRefund = $afterSaleService->isAutoRefund($order);

            if ($autoRefund) {
                //退款到余额
                $afterSaleService->refundToUserBalance($order, $afterSale['user_id'], $afterSale['refund_amount'], $afterSale['id']);
                //状态修改为完成
                $status = AfterSaleService::STATUS_COMPLETED;
                //添加操作记录
                $afterSaleService->addAfterSaleLog($afterSale, 'system', 0, $status);
            } else {
                $status         = AfterSaleService::STATUS_PENDING;//申请状态
                //添加操作记录
                $afterSaleService->addAfterSaleLog($afterSale, 'user', $userId, $status, $images, ['reason' => $reason,]);
            }

            //更新订单及产品状态
            $afterSaleService->updateAfterSaleAndOrderStatus($afterSale, $status, $type);
            // 提交事务
            Db::commit();
            //发送邮件给商家
//            MailService::sellerSaleAfter($afterSale, $order['ordernumber'], ThApplyService::getStatusText($afterSale['type']));

            //发送通知
            try {
                $afterSaleService->sendAfterSaleAppNotice($afterSale, $status);
                $afterSaleService->sendAfterSaleAppNoticeToSeller($afterSale, $status);
            } catch (\Exception $e) {
                Log::notice($e);
            }

            datamsg(200, '申请成功', [
                'id'          => $afterSale['id'],
                'as_order_no' => $afterSale['as_order_no'],
            ], false);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, $e->getMessage());
        }
    }

    /**
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function info()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }
        $id           = input('post.id');
        $order_number = input('post.order_number');
        if ($id == '' || $id == null) {
            $order_id  = Db::name('order')
                ->where('ordernumber', $order_number)
                ->value('id');
            $afterSale = Db::name('order_after_sale')
                ->where('order_id', $order_id)
                ->where('user_id', $userId)
                ->find();
        } else {
            $afterSale = Db::name('order_after_sale')
                ->where('id', $id)
                ->where('user_id', $userId)
                ->find();
        }

        if ($afterSale == null) {
            datamsg(400, '找不到相关订单');
        }

        $order = \app\api\model\Order::fetchByID($afterSale['order_id']);
        $afterSale['order_number'] = $order->ordernumber ?? '';

        $afterSale['images'] = json_decode($afterSale['images'], true);
        $logs                = Db::name('order_after_sale_log')
            ->where('after_sale_id', $afterSale['id'])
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

        $goods        = Db::name('order_goods')
            ->field('goods_name,thumb_url,goods_attr_str,price,goods_num,goods_attr_id')
            ->where('order_id', $afterSale['order_id'])
            ->where('goods_id', $afterSale['goods_id'])
            ->find();



        $goods['thumb_url']        = url_format($goods['thumb_url']);

        $afterSale['logs']          = $logs;
        $afterSale['goods']         = $goods;

        $afterSale['apply_status_label'] = lang(AfterSaleService::getStatusName($afterSale['status']));
        $afterSale['shop_shdz']          = ThApplyService::getAfterSalesAddress($afterSale['order_id'], $afterSale['shop_id']);
        $afterSale['return']             = Db::name('tui_wuliu')->where(['after_sale_id' => $afterSale['id']])->field('ps_name,ps_num')->find();
        $afterSale['reason']             = lang($afterSale['reason']);
        return api_return($afterSale);
    }

    public function cancel()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }

        $id = input('post.id');

        $afterSale = Db::name('order_after_sale')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->find();
        if ($afterSale == null) {
            datamsg(400, '找不到相关订单');
        }

        $afterService = new AfterSaleService();
        $status       = AfterSaleService::STATUS_CLOSED;

        if ($afterSale['status'] == AfterSaleService::STATUS_COMPLETED) {
            datamsg(400, '当前申请状态不允许此操作');
        }
        //修改状态
        $afterService->updateAfterSaleAndOrderStatus($afterSale, $status);
        //添加记录
        $afterService->addAfterSaleLog($afterSale, 'user', $userId, $status);

        return api_return();
    }

    //添加退货信息
    public function addExpressInfo()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }

        $as_order_no  = input('post.th_number');
        $tracking_no  = input('post.ps_num');
        $express_name = input('post.ps_name');

        $afterSale = Db::name('order_after_sale')
            ->where('as_order_no', $as_order_no)
            ->where('user_id', $userId)
            ->find();
        if ($afterSale == null) {
            datamsg(400, '找不到相关订单');
        }
        if ($express_name == null || $tracking_no == null) {
            datamsg(400, '请完善物流信息');
        }

        $afterSaleService = new AfterSaleService();
        $status       = AfterSaleService::STATUS_SHIPPED;

        if ($afterSale['status'] == AfterSaleService::STATUS_COMPLETED) {
            datamsg(400, '当前申请状态不允许此操作');
        }

        db()->startTrans();
        try {
            //添加物流信息
            $afterSaleService->addExpressInfo($afterSale['id'], $express_name, $tracking_no);
            //更新状态
            $afterSaleService->updateAfterSaleAndOrderStatus($afterSale, $status);
            //添加操作记录
            $afterSaleService->addAfterSaleLog($afterSale, 'user', $userId, $status, [], [
                'express_name' => $express_name,
                'tracking_no'  => $tracking_no,
            ]);
            db()->commit();
        } catch (\Exception $e) {
            Log::notice($e);
            db()->rollback();
        }

        try {
            //发送通知
            $afterSaleService->sendAfterSaleAppNoticeToSeller($afterSale, $status);
        } catch (\Exception $e) {
            Log::notice($e);
        }

        return api_return();
    }

    /**
     * 获取购买订单信息
     */
    public function getOrderInfo()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $userId = (int)$tokenRes['user_id'];

        $goods_quantity = (int)input('post.goods_quantity', 1) ?: 1;
        $is_refund_fee  = (int)input('post.is_refund_fee', 1) ?: 1;

        $order_number = trim(input('post.order_number')) ?: null;

        $order = (function() use($userId, $order_number){
            if (!$order_number) {
                datamsg(400, '参数错误');
            }
            $order = Db::name('order')->alias('a')
                ->join('sp_order_goods b', 'a.id=b.order_id')
                ->field("a.*,b.goods_name,b.goods_id,b.goods_shop_id,b.goods_name,b.thumb_url,b.goods_attr_id,b.goods_attr_str,b.price,b.goods_num,a.coupon_price,a.freight,b.goods_attr_id")
                ->where(['a.ordernumber' => $order_number, 'a.user_id' => $userId])
                ->find();

            if (!$order) {
                datamsg(400, '未找到相关订单信息');
            }

            $order['thumb_url'] = url_format($order['thumb_url']);

            return $order;
        })();

        try {
            $order['refund_amount'] = (new AfterSaleService())->getRefundAmount($order, $goods_quantity, $is_refund_fee);
        } catch (\InvalidArgumentException $e) {
            datamsg(400, '参数错误');
        }

        datamsg(200, '操作成功', $order);
    }
}
