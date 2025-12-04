<?php

namespace app\api\controller;

use app\api\model\OrderTimeout;
use app\api\model\Thcate;
use app\api\validate\AfterSaleApply as ApplyValidate;
use app\internal\model\Thmess;
use app\Service\MailService;
use app\Service\ThApplyService;
use think\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\Exception;
use think\exception\DbException;
use think\Log;

class ThApply extends Common
{

    /**
     * 售后订单列表
     * @param $page，页码
     * @param $filter，类型：1处理中，2已拒绝，3已撤销，4已完成
     * @return void
     * @throws \think\exception\DbException
     */
    public function order()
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
        if (!$filter || !in_array($filter, [1, 2, 3, 4])) {
            $filter = 1;
        }
        $where = [];

        //搜索
        $where_search = [];
        if (input('post.search')) {
            $where_search = ['a.th_number|b.goods_name', 'like', '%' . input('post.search') . '%'];
        }

        switch ($filter) {
            //处理中
            case 1:
                $where = ['a.apply_status' => ['in', [0, 1, 2, 6]]];
                $sort  = ['a.apply_time' => 'desc', 'a.id' => 'desc'];
                break;
            //已拒绝
            case 2:
                $where = ['a.apply_status' => 3];
                $sort  = ['a.refuse_time' => 'desc', 'a.id' => 'desc'];
                break;
            //已撤销
            case 3:
                $where = ['a.apply_status' => 5];
                $sort  = ['a.che_time' => 'desc', 'a.id' => 'desc'];
                break;
            //已完成
            case 4:
                $where = ['a.apply_status' => 4];
                $sort  = ['a.com_time' => 'desc', 'a.id' => 'desc'];
                break;
        }

        $data = Db::name('th_apply')->alias('a')
            ->join('order_goods b', 'a.orgoods_id = b.id')
            ->field('a.id,a.th_number,a.refund_price,b.goods_name,b.thumb_url,b.goods_attr_str,b.price,b.goods_num,b.status')
            ->where(['a.user_id' => $userId])
            ->where($where)
            ->where($where_search)
            ->order($sort)
            ->paginate(['list_rows' => $size, 'page' => $page]);
        datamsg(200, '获取订单信息成功', set_lang($data));
    }

    /**
     * 售后订单详情
     * @param $th_number，售后订单编号
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function details()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];

        if (!input('post.th_number')) {
            datamsg(400, '缺少订单号', ['status' => 400]);
        }
        $th_number = input('post.th_number');

        $info               = Db::name('th_apply')->where(['user_id' => $userId, 'th_number' => $th_number])->find();
        $apply_status_label = [
            0 => '商家处理中',
            1 => '商家退款中',
            2 => '商品待寄回',
            3 => '申请已拒绝',
            4 => '已完成',
            5 => '已撤销',
            6 => '平台处理中',
            7 => '商品已寄回',
        ];
        $info['filter']     = $info['apply_status'];
        if ($info['apply_status'] == 2 && $info['dcfh_status'] == 1) {
            $info['filter'] = 7;
        }
        $info['apply_status_label'] = lang($apply_status_label[$info['filter']]);
        $info['apply_time_date']    = date('Y-m-d H:i:s', $info['apply_time']);
        $info['agree_time_date']    = date('Y-m-d H:i:s', $info['agree_time']);
        $info['dakuan_time_date']   = date('Y-m-d H:i:s', $info['dakuan_time']);
        $info['com_time_date']      = date('Y-m-d H:i:s', $info['com_time']);
        if (!$info) {
            datamsg(400, '找不到相关订单', ['status' => 400]);
        }

        $info['goods']      = Db::name('order_goods')
            ->where('id', $info['orgoods_id'])
            ->field('goods_id,goods_name,thumb_url,goods_attr_str,price,goods_num,th_status')
            ->find();
        $info['imgList']    = Db::name('thapply_pic')->where(['th_id' => $info['id']])->column('img_url');
        $shop_data          = Db::name('shop_admin')->where(['shop_id' => $info['shop_id']])->find();
        $info['shop_phone'] = $shop_data['country_code'] . $shop_data['phone'];
        $info['shop_shdz']  = ThApplyService::getAfterSalesAddress($info['order_id'], $info['shop_id']);
        $info['tui_wuliu']  = Db::name('tui_wuliu')->where(['th_id' => $info['id']])->find();

        //退货寄回显示单号
        if ($info['dcfh_status'] == 1) {
            $tui_wuliu      = Db::name('tui_wuliu')->where(['th_id' => $info['id']])->field('ps_name,ps_num,logistics_id')->find();
            $info['return'] = $tui_wuliu;
        }

        datamsg(200, '获取订单详情成功', set_lang($info));
    }

    /**
     * 退换货种类信息
     * @param $type，类型：1我要退款（无需退货），2我要退货退款，3我要换货
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function get_type()
    {
        $type = input('post.type', 0);
        //退换种类
        $data = Db::name('thcate')
            ->where('is_show', 1)
            ->where('id', $type)
            ->order('sort asc')
            ->find();
        if (!$data) {
            datamsg(400, '获取相关信息失败', ['status' => 400]);
        }
        //申请原因
        $data['reason'] = Db::name('thmess')->where('cate_id', $data['id'])->select();
        foreach ($data['reason'] as $k => $v) {
            $data['reason'][$k]['mess'] = lang($v['mess']);
        }
        datamsg(200, '获取相关退换方式成功', $data);
    }

    /**
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function get_refund_type()
    {
        //退换种类
        $tokenRes = $this->checkToken(input('post.token') ? 1 : 0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $orderID = (int)input('post.order_id') ?: null;

        $order = $orderID ? \app\api\model\Order::fetchByID($orderID) : null;

        switch (true) {
            case $order && $order->isWaitShopShipping():
            case $order && $order->isWaitSupplierShipping():
                $thCates = Thcate::fetchListByWaitShipping();
                break;
            default:
                $thCates = Thcate::fetchListByShipped();
                break;
        }

        if (!$thCates) {
            datamsg(400, '获取相关信息失败', ['status' => 400], false);
        }

        $resultData = (function () use ($thCates) {
            $thCates = load_relation($thCates, Thcate::RELATION_THMESSES);
            return array_reduce($thCates, function (array $carry, Thcate $thCate) {
                $data = array_merge(
                    $thCate->hidden([Thcate::RELATION_THMESSES])->toArray(),
                    ['reason' => array_map(fn (Thmess $thmess) => $thmess->toArray(), $thCate->thmesses)],
                );
                return array_merge($carry, [$data]);
            }, []);
        })();

        datamsg(200, '获取相关退换方式成功', set_lang($resultData));
    }

    /**
     * 申请售后提交
     * @param $order_number，订单编号
     * @param $th_cate，退换货类型
     * @param $reason_id，退换原因
     * @param $images，图片
     * @param $th_content，退款说明
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function apply()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $userId = $tokenRes['user_id'];

        $validate = new ApplyValidate();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError(), ['status' => 400], false);
        }
        unset($validate);

        $order_num  = trim(input('post.order_number'));
        $th_cate    = (int)input('post.th_cate');
        $reason_id  = (int)input('post.reason_id');
        $th_content = input('post.th_content') ? trim(input('post.th_content')) : '';
        $thpicres   = input('post.images') ?: null;

        // 获取订单
        $order = (function () use ($order_num): \app\api\model\Order {
            $order = \app\api\model\Order::fetchByOrderNumber($order_num);
            if (!$order || !$order->isPaid()) {
                datamsg(400, '找不到相关订单', ['status' => 400], false);
            }

            if ($order->isWaitReceived()) {
                datamsg(400,'请先确认收货，再申请售后', ['status' => 400], false);
            }

            if (!$order->order_goods || !$order->order_goods->isNormal()) {
                datamsg(400, '找不到相关订单', ['status' => 400], false);
            }
        })();

        //申请原因
        $th_reason = (function () use ($reason_id) {
            $thmess = \app\api\model\Thmess::fetchByID($reason_id);
            if (!$thmess) {
                datamsg(400, '请选择退换原因', ['status' => 400], false);
            }

            return $thmess->mess;
        })();

        //商家审核过期时间
        $check_timeout = time() + OrderTimeout::afterSaleSeconds();

        //售后订单号
        $th_number = 'T' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
        $applys    = Db::name('th_apply')->where('th_number', $th_number)->find();
        if (!empty($applys)) {
            datamsg(400, '此订单已申请售后', ['status' => 400]);
        }
        $data = [
            'th_number'     => $th_number,
            'order_id'      => $order->id,
            'user_id'       => $userId,
            'shop_id'       => $order->shop_id,
            'orgoods_id'    => $order->order_goods->id,
            'sh_type'       => $order->fh_status,
            'th_reason'     => $th_reason,
            'th_content'    => $th_content,
            'tui_num'       => $order->order_goods->goods_num,
            'refund_price'  => $order->total_price,
            'status'        => $th_cate,
            'apply_time'    => time(),
            'check_timeout' => $check_timeout,
            'supplier_id'   => $order->supplier_id,
        ];
        // 启动事务
        Db::startTrans();
        try {
            $is_refund = false;
            //订单未发货，买家退款时，无需审核，直接退款
            if ($th_cate == 1 && ($order->isWaitShopShipping() || $order->isWaitSupplierShipping())) {
                $data['apply_status']  = 4;
                $data['agree_time']    = time();
                $data['com_time']      = time();
                $data['com_time']      = time();
                $data['dakuan_status'] = 1;
                $data['dakuan_time']   = time();
                $is_refund             = true;
            }
            if ($order['fh_status'] == 1 && $order['is_send_out'] == 1) {
                $data['apply_status'] = 6;
            }
            //添加售后订单
            $th_id = Db::name('th_apply')->insertGetId($data);
            //更改订单状态
            Db::name('order')->where('id', $order['id'])->update(['shouhou' => 1]);
            //更改订单商品状态
            Db::name('order_goods')->where('id', $order_goods['id'])->update([
                'th_status' => 1,
                'status'    => $th_cate,
            ]);
            //图片
            if ($thpicres) {
                foreach (explode(',', $thpicres) as $v) {
                    Db::name('thapply_pic')->insert(['th_id' => $th_id, 'img_url' => $v]);
                }
            }
            //订单未发货，买家退款时，无需审核，直接退款，
            if ($is_refund) {
                if ($order['zf_type'] != 3) {
                    //将订单金额退还到会员的余额
                    $memberInfo = Db::name('member')->where(['id' => $order['user_id']])->find();
                    Db::name('balance_record')->insert([
                        'create_time' => time(),
                        'uid'         => $userId,
                        'amount'      => $order['total_price'],
                        'old_balance' => $memberInfo['balance'],
                        'new_balance' => $memberInfo['balance'] + $order['total_price'],
                        'status'      => 1,
                        'type'        => 2,
                        'table'       => 'th_apply',
                        'table_id'    => $th_id,
                    ]);
                    Db::name('member')->where(['id' => $order['user_id']])->update(['balance' => $memberInfo['balance'] + $order['total_price']]);
                }
                //更改订单商品状态
                Db::name('order_goods')->where('id', $order_goods['id'])->update(['th_status' => 6]);

                //商家退款
                if ($order['fh_status'] == 1) {
                    ThApplyService::handleSellerWalletRefund($order['shop_id'], $order['id'], $th_id);
                }
                //更改订单状态
                Db::name('order')->where('id', $order['id'])->update(['order_status' => 3]);
            }
            // 提交事务
            Db::commit();

            //发送邮件给商家
            try {
                MailService::sellerSaleAfter($data, $order['ordernumber'], ThApplyService::getStatusText($data['status']));
            } catch (\Exception $e) {
                Log::error('邮件发送失败：' . $e->getMessage());
            }

            datamsg(200, '申请成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '申请失败', ['status' => 400]);
        }
    }

    /**
     * 撤销售后申请
     * @param $th_number，售后订单编号
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function revoke()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }

        if (!input('post.th_number')) {
            datamsg(400, '缺少退换流水号', ['status' => 400]);
        }
        $th_number = input('post.th_number');

        $applys = Db::name('th_apply')->where(['th_number' => $th_number, 'user_id' => $userId, 'apply_status' => 0])->find();
        if (!$applys) {
            datamsg(400, '找不到相关退换货申请信息', ['status' => 400]);
        }

        // 启动事务
        Db::startTrans();
        try {
            //更改退款订单状态
            Db::name('th_apply')->where('id', $applys['id'])->update(['apply_status' => 5, 'che_time' => time()]);
            //更改订单商品状态
            Db::name('order_goods')->where('id', $applys['orgoods_id'])->update(['th_status' => 0, 'status' => 0]);
            //更改订单状态
            Db::name('order')->where('id', $applys['order_id'])->update(['shouhou' => 0]);

            // 提交事务
            Db::commit();
            datamsg(200, '撤销退换申请成功', ['status' => 200]);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '撤销退换申请失败', ['status' => 400]);
        }
    }

    /**
     * 获取退货物流公司列表
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function get_send()
    {
        $list = Db::name('logistics')->where('is_show', 1)->order('sort', 'asc')->select();
        datamsg(200, '成功', $list);
    }

    /**
     * 用户退货发货
     * @param $th_number，售后订单编号
     * @param $ps_name，物流名称
     * @param $ps_num，物流单号
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function send()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }

        if (!input('post.th_number')) {
            datamsg(400, '缺少退换流水号', ['status' => 400]);
        }
        if (!input('post.ps_name') || !input('post.ps_num')) {
            datamsg(400, '请完善物流信息', ['status' => 400]);
        }
        $th_number = input('post.th_number');
        $ps_name   = input('post.ps_name');
        $ps_num    = input('post.ps_num');

        $info = Db::name('th_apply')->where(['th_number' => $th_number, 'user_id' => $userId])->find();
        if (empty($info)) {
            datamsg(400, '找不到相关退换货申请信息', ['status' => 400]);
        }

        // 启动事务
        Db::startTrans();
        try {
            //添加用户退货物流信息
            Db::name('tui_wuliu')->insertGetId([
                'ps_name' => $ps_name,
                'ps_num'  => $ps_num,
                'th_id'   => $info['id'],
            ]);

            //更改退款订单状态
            Db::name('th_apply')->where('id', $info['id'])->update([
                'apply_status' => 1,
                'dcfh_status'  => 1,
                'dcfh_time'    => time(),
            ]);
            // 提交事务
            Db::commit();
            datamsg(200, '提交成功', ['status' => 200]);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '提交失败', ['status' => 400]);
        }
    }

    /**
     * 获取购买订单信息
     * @param $order_number，订单编号
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getOrderInfo()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId       = $tokenRes['user_id'];
        $order_number = input('post.order_number');
        if (!$order_number) {
            datamsg(400, '参数错误');
        }
        $order = Db::name('order')->alias('a')
            ->join('sp_order_goods b', 'a.id=b.order_id')
            ->field("a.*,b.goods_name,b.goods_id,b.goods_shop_id,b.goods_name,b.thumb_url,b.goods_attr_id,b.goods_attr_str,b.price,b.goods_num")
            ->where(['a.ordernumber' => $order_number])
            ->find();
        if (!$order) {
            datamsg(400, '未找到相关订单信息');
        }
        datamsg(200, '操作成功', $order);
    }

    public function stRefundLogistics()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId      = $tokenRes['user_id'];
        $th_number   = input('post.th_number');
        $thApplyData = Db::name('th_apply')->where(['user_id' => $userId, 'th_number' => $th_number])->find();
        if (empty($thApplyData)) {
            datamsg(400, '未找到相关订单信息');
        }
        if ($thApplyData['apply_status'] != 2) {
            datamsg(400, '未找到相关订单信息');
        }
        $logistics_id  = input('post.logistics_id');
        $ps_num        = input('post.ps_num');
        $logisticsData = Db::name('logistics')->where(['id' => $logistics_id])->find();
        Db::startTrans();
        try {
            Db::name('th_apply')->where(['id' => $thApplyData['id']])->update([
                'dcfh_status'  => 1,
                'apply_status' => 1,
                'dcfh_time'    => time(),
            ]);
            Db::name('tui_wuliu')->insert([
                'ps_name'      => $logisticsData['log_name'],
                'ps_num'       => $ps_num,
                'telephone'    => $logisticsData['telephone'],
                'th_id'        => $thApplyData['id'],
                'logistics_id' => $logistics_id,
            ]);
            Db::name('order_goods')->where(['order_id' => $thApplyData['order_id']])->update([
                'th_status' => 7,
            ]);
            Db::commit();
            datamsg(200, '操作成功');
        } catch (Exception $e) {
            Db::rollback();
            datamsg(400, '操作失败', $e->getMessage());
        }

    }
}
