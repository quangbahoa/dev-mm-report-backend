<?php

namespace app\supplieradmin\controller;

use app\api\model\Goods as GoodsModel;
use app\api\model\GoodsOption;
use app\Service\ExportService;
use app\Service\OrderService;
use think\Db;
use think\Log;

class Order extends Common
{

    public function lst()
    {
        $filter = input('filter/d', 10, fn($val) => in_array($val, [1, 2, 3, 4, 5, 6]) ? (int)$val : 10);

        $keyword    = input('keyword/s', '', 'trim');
        $shop_id    = input('shop_id/d', '', 0);
        $express_no = input('express_no/s', '', 'trim');
        $zf_type    = input('zf_type/d', 0);
        $starttime  = input('starttime/s', '');
        $endtime    = input('endtime/s', '');

        $field = [
            'order.id',
            'order.ordernumber',
            'shop.id as shop_id',
            'order.order_status',
            'order.supplier_send',
            'p.total_price',
            'p.order_number',
            'order.addtime',
            'express.ps_num',
            'member.user_name',
            'order.telephone',
            'order.province',
            'order.city',
            'order.area',
            'order.address',
            'order.freight',
            'order.fh_time',
            'order.freight',
            'order.state',
            'order.fh_status',
            'express.has_edit',
        ];

        $query = Db::name('order')->alias('order')
            ->join('order_wuliu express', 'express.order_id = order.id', 'LEFT')
            ->join('member member', 'member.id = order.user_id')
            ->join('shops shop', 'order.shop_id = shop.id')
            ->join('order_purchase p', 'order.id = p.order_id', 'LEFT')
            ->field(implode(',', $field))
            ->where('order.state', 1)
            ->where('order.shouhou', 0)
            ->where('order.supplier_id', 0)
            ->order(['order.id' => 'desc']);

        switch ($filter) {
            case 1:
                $query->where('order.supplier_send', 0)->where('order.fh_status', 1);
                break;
            case 2:
                $query->where('order.supplier_send', '>', 0);
                break;
            case 3:
                $query->where('order.order_status', 1);
                break;
            case 4:
                $query->where('order.state', 0);
                break;
            case 5:
                $query->where('order.order_status', 3);
                break;
            case 6:
                $query->where('order.fh_status', 0);
                break;
            case 10: // 全部
            default:
                break;
        }

        // 搜索
        if ($keyword !== '') {
            $query->where('order.ordernumber', 'like', "%{$keyword}%");
        }

        if ($shop_id !== '') {
            $query->where('shop.id', '=', $shop_id);
        }

        if ($express_no !== '') {
            $query->where('express.ps_num', '=', $express_no);
        }

        if ($zf_type !== 0) {
            $query->where('order.zf_type', $zf_type);
        }

        if ($starttime !== '') {
            $query->where('order.addtime', '>=', (new \DateTimeImmutable($starttime))->setTime(0, 0, 0)->getTimestamp());
        }

        if ($endtime !== '') {
            $query->where('order.addtime', '<=', (new \DateTimeImmutable($endtime))->setTime(23, 59, 59)->getTimestamp());
        }

        //TODO 查询优化
        $list = $query->paginate(self::DEFAULT_PAGE_SIZE, false, ['query' => input()])->each(function ($item) {
            $orderGoods            = Db::name('order_goods')->where('order_id', $item['id'])->find();
            $item['sku']           = $item['id'] . '-' . $orderGoods['goods_attr_str'];
            $item['addtime']       = date('Y-m-d H:i:s', $item['addtime']);
            $item['fh_time']       = $item['fh_time'] ? date('Y-m-d H:i:s', $item['fh_time']) : '';
            $item['supplier_send'] = $item['supplier_send'] ? date('Y-m-d H:i:s', $item['supplier_send']) : '';
            $status                = '';
            if ($item['state'] == 0) {
                $status = '待支付';
            } else if ($item['fh_status'] == 0) {
                $status = '待提货';
            } else if ($item['supplier_send'] == 0) {
                $status = '待发货';
            } else if ($item['order_status'] == 1) {
                $status = '已完成';
            } else if ($item['order_status'] == 3) {
                $status = '已取消';
            } else if ($item['supplier_send'] > 0) {
                $status = '已发货';
            }
            $item['order_status_show'] = $status;
            return $item;
        });

        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $list->render());// 赋值分页输出
        $this->assign('pnum', input('page/d', 1));
        $this->assign('filter', $filter);

        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }
        return $this->fetch('lst');
    }


    /**
     * @return mixed
     * @throws \think\exception\DbException
     * @deprecated 废弃 改用 lst
     */
    public function lst_old()
    {
        $filter = input('filter');
        if (!$filter || !in_array($filter, [1, 2, 3, 4, 5, 6, 10])) {
            $filter = 10;
        }

        switch ($filter) {
            //待发货:买家已付款,商家超时发货
            case 1:
                $where = [
                    'a.state'    => ['=', 1], 'a.fh_status' => ['=', 0],
                    'a.send_out' => ['<', time()],
                ];
                break;
            //已发货:平台已发货,买家未确认收货
            case 2:
                $where['a.supplier_send'] = ['>', 0];
                break;
            //已完成:买家已确认收货
            case 3:
                $where['a.order_status'] = ['=', 1];
                break;
            //待支付:等待买家付款
            case 4:
                $where['a.state'] = ['=', 0];
                break;
            //已关闭:买家已取消
            case 5:
                $where['a.order_status'] = ['=', 3];
                break;
            //已申请发货:商家已付款
            case 6:
                $where = ['c.state' => 1, 'a.order_status' => 0, 'a.supplier_send' => 0];
                break;
            //全部
            case 10:
                $where = [];
                break;
        }

        //搜索
        $keyword = '';
        if (input('post.keyword')) {
            $keyword                 = input('post.keyword');
            $search['a.ordernumber'] = ['like', '%' . $keyword . '%'];
        }
        $shop_name = '';
        if (input('post.shop_name')) {
            $shop_name             = input('post.shop_name');
            $search['b.shop_name'] = ['like', '%' . $shop_name . '%'];
        }
        $zf_type = 0;
        if (input('post.zf_type')) {
            $zf_type             = input('post.zf_type');
            $search['a.zf_type'] = ['=', $zf_type];
        }
        $starttime = 0;
        if (input('post.starttime')) {
            $starttime           = strtotime(input('post.starttime') . ' 00:00:00');
            $search['a.addtime'] = ['>', $starttime];
        }
        $endtime = 0;
        if (input('post.endtime')) {
            $endtime             = strtotime(input('post.endtime') . ' 23:59:59');
            $search['a.addtime'] = ['<', $endtime];
            if (input('post.starttime')) {
                $search['a.addtime'] = ['between', [$starttime, $endtime]];
            }
        }

        //TODO 查询优化
        $list = Db::name('order')->alias('a')
            ->join('shops b', 'a.shop_id = b.id')
            ->join('order_purchase c', 'a.id = c.order_id')
            ->join('member d', 'a.user_id = d.id')
            ->join('th_apply', 'a.id = th_apply.order_id', 'left')
            ->field('a.id,a.ordernumber,b.shop_name,a.state,a.fh_status,a.order_status,a.supplier_send,
            d.user_name,d.phone,c.total_price,a.addtime,c.state as shop_state')
            ->where(['th_apply.is_to_admin' => 2, 'a.supplier_id' => 0])
            ->where($where)
            ->where($search)
            ->whereOr('th_apply.order_id', null)
            ->order(['a.addtime' => 'desc'])
            ->paginate(25);
        $page = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign('filter', $filter);
        $this->assign('pnum', $pnum);
        $this->assign('keyword', $keyword);
        $this->assign('shop_name', $shop_name);
        $this->assign('zf_type', $zf_type);
        $this->assign('starttime', $starttime);
        $this->assign('endtime', $endtime);
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('list', $list);// 赋值数据集
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }

    public function info()
    {
        if (input('id')) {
            $id = input('id');

            $orders = Db::name('order')->alias('a')
                ->join('shops b', 'a.shop_id = b.id')
                ->join('order_purchase c', 'a.id = c.order_id', 'LEFT')
                ->join('member d', 'a.user_id = d.id')
                ->join('order_wuliu e', 'a.id = e.order_id', 'LEFT')
                ->field('a.id,a.purchase_freight,a.ordernumber,b.shop_name,a.state,a.fh_status,a.order_status,a.supplier_send,
                a.pay_time,a.zf_type,c.pay_time as shop_pay,c.zf_type as shop_pay_type,e.ps_name,e.ps_num,a.coll_time,
                d.user_name,d.phone,a.total_price,c.total_price as purchase_total_price,a.addtime,c.state as shop_state,a.contacts,a.telephone,a.country,a.province,
                a.city,a.area,a.address,a.goods_price,a.freight,a.tax_price,a.youhui_price')
                ->where('a.id', $id)
                ->find();
            if ($orders['state'] == 1 && $orders['fh_status'] == 0 && $orders['send_out'] < time()) {
                $orders['zhuangtai'] = '待发货';
                $orders['filter']    = 1;
            } elseif ($orders['supplier_send'] > 0) {
                $orders['zhuangtai'] = '已发货';
                $orders['filter']    = 2;
            } elseif ($orders['order_status'] == 1) {
                $orders['zhuangtai'] = '已完成';
                $orders['filter']    = 3;
            } elseif ($orders['state'] == 0) {
                $orders['zhuangtai'] = '待支付';
                $orders['filter']    = 4;
            } elseif ($orders['order_status'] == 3) {
                $orders['zhuangtai'] = '已取消';
                $orders['filter']    = 5;
            } elseif ($orders['shop_state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 0 && $orders['supplier_send'] == 0) {
                $orders['zhuangtai'] = '已申请发货';
                $orders['filter']    = 6;
            }

            if ($orders['zf_type'] == 1) {
                $orders['zf_type'] = '余额支付';
            } else {
                $orders['zf_type'] = '';
            }
            if ($orders['shop_pay_type'] == 1) {
                $orders['shop_pay_type'] = '余额支付';
            } else {
                $orders['shop_pay_type'] = '';
            }

            $orders['pay_time']      = empty($orders['pay_time']) ? '' : date('Y-m-d H:i:s');
            $orders['shop_pay']      = empty($orders['shop_pay']) ? '' : date('Y-m-d H:i:s');
            $orders['coll_time']     = empty($orders['coll_time']) ? '' : date('Y-m-d H:i:s');
            $orders['supplier_send'] = empty($orders['supplier_send']) ? '' : date('Y-m-d H:i:s');

            $orderService = new OrderService();
            $order_purchase = Db::name('order_purchase')->where('order_id', $orders['id'])->find();
            //订单商品
            $order_goods = Db::name('order_goods')->where('order_id', $orders['id'])->select();
            foreach ($order_goods as $k => $v) {
                $order_goods[$k]['dan_price'] = sprintf("%.2f", $order_purchase['price'] * $v['goods_num']);
                $order_goods[$k] = $orderService->thumbUrlRow($order_goods[$k]);
            }

            //物流
            $logistics = Db::name('logistics')
                ->where('is_show', 1)
                ->order(['sort' => 'asc', 'id' => 'asc'])
                ->select();


            $stock_log = Db::name('shop_stock_log')->where('purchase_id', $order_purchase['id'])->select();

            foreach ($stock_log as &$item) {
                $item['num'] = abs($item['num']);
                $item['sku'] = Db::name('goods_option')->where('id', $item['option_id'])->value('title');
                if ($item['sku'] == null) {
                    $item['sku'] = lang('默认');
                }
                $shop_stock         = Db::name('shop_stock')->where('id', $item['stock_id'])->find();
                $item['goods_name'] = Db::name('goods')->where('id', $shop_stock['goods_id'])->value('goods_name');
                $item['source'] = lang($item['source']);
            }

            $orders['mobile']    = $orders['phone'];
            $orders['user_name'] = mb_substr($orders['user_name'], 0, 1) . '***' . mb_substr($orders['user_name'], -1);
            $orders['phone']     = mb_substr($orders['phone'], 0, 1) . '******' . mb_substr($orders['phone'], -1);


            $goods = Db::name('order_goods')->alias('a')->join('goods b', 'a.goods_id = b.id')->where(['a.order_id' => $orders['id']])->field("b.tax_rate,b.id,a.goods_attr_id,b.shop_price")->find();
            if ($goods['hasoption'] == 1) {
                //多规格售价
                $goods_option = (new GoodsOption())->getGoodsOption($goods['id'], $goods['goods_attr_id']);
                if ($goods_option != null) {
                    $shopprice = $goods_option['shop_price'];
                }
            } else {
                $shopprice = $goods['shop_price'];
            }

            $orders['tax_price'] = GoodsModel::tax_price((float)$shopprice, (float)$goods['tax_rate']);


            $this->assign('logistics', $logistics);
            $this->assign('orders', $orders);
            $this->assign('order_goods', $order_goods);
            $this->assign('order_purchase', $order_purchase);
            $this->assign('stock_log', $stock_log);
            return $this->fetch();
        } else {
            $this->error('缺少订单信息');
        }
    }

    //发货
    public function send()
    {
        if (request()->isPost()) {
            if (input('post.order_id')) {
                $order_id = input('post.order_id');
                $orders   = Db::name('order')->where('id', $order_id)->find();
                if ($orders) {
                    if ($orders['shouhou'] == 0) {
                        // 启动事务
                        Db::startTrans();
                        try {
                            $data['supplier_send'] = time();
                            if ($orders['fh_status'] == 0) {//商家未申请发货
                                //自动收货时间
                                $order_config = Db::name('order_timeout')->where('id', 1)->find();
                                $zdsh_time    = empty($order_config['order_confirm']) ? 7 : $order_config['order_confirm'];
                                $zdsh_time    = time() + ($zdsh_time * 86400);

                                //超时发货罚款
                                $deduct = empty($order_config['send_timeout']) ? 1 : $order_config['send_timeout'];
                                // $fine   = round($orders['total_price'] * ($deduct / 100), 2);
                                $fine   = round($orders['total_price'] * ($deduct / 100)); // 除去小数点
                                if (!empty($order_config['send_timeout_max']) && $fine > $order_config['send_timeout_max']) {
                                    $fine = $order_config['send_timeout_max'];
                                }
                                if (!empty($order_config['send_timeout_min']) && $fine < $order_config['send_timeout_min']) {
                                    $fine = $order_config['send_timeout_min'];
                                }

                                $data['fh_status'] = 1;
                                $data['fh_time']   = time();
                                $data['zdsh_time'] = $zdsh_time;
                                $data['is_fine']   = empty($fine) ? 0 : 1;
                                $data['fine']      = empty($fine) ? 0 : $fine;
                            }

                            //更改采购订单状态
                            $order_purchase = Db::name('order_purchase')->where('order_id', $order_id)->find();
                            if ($order_purchase) {
                                Db::name('order_purchase')->where('order_id', $order_id)->update([
                                    'fh_status' => 1,
                                ]);
                            }
                            //更改订单状态
                            Db::name('order')->where('id', $order_id)->update($data);

                            //添加订单物流信息
                            $order_wuliu_id = Db::name('order_wuliu')->insert([
                                'ps_name'  => input('post.ps_name'),
                                'ps_num'   => input('post.ps_num'),
                                'order_id' => $order_id,
                            ]);

                            // 提交事务
                            Db::commit();

                            try{
                                (new OrderService())->addOrderWuliuLog(['id' => $order_wuliu_id, 'ps_name' => input('post.ps_name'), 'ps_num' => input('post.ps_num')], session('suppliersh_id'), 'supplier', 0);
                            } catch (\Exception $e) {
                                Log::notice($e->getMessage());
                            }

                            $value = ['status' => 1, 'mess' => '发货成功'];
                        } catch (\Exception $e) {
                            Log::info('发货失败：' . $e->getMessage());
                            // 回滚事务
                            Db::rollback();
                            $value = ['status' => 0, 'mess' => '发货失败'];
                        }
                    } else {
                        $value = ['status' => 0, 'mess' => '订单存在商品在申请退款中，请处理后发货'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '找不到相关待发货订单，发货失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '缺少订单信息，发货失败'];
            }
            return json($value);
        }
    }

    //修改运单号  只能改一次
    public function edit_send()
    {
        if (request()->isAjax()) {

            $id      = input('post.order_id');
            $ps_name = input('post.ps_name');
            $ps_num  = input('post.ps_num');

            $order = Db::name('order')
                ->where('id', $id)
                ->find();
            if ((int)$order['is_show'] !== 1 || (int)$order['state'] !== 1 || (int)$order['fh_status'] !== 1 || (int)$order['order_status'] !== 0) {
                return json(['status' => 0, 'mess' => '订单信息错误']);
            }
            $orderWuliu = Db::name('order_wuliu')->where('order_id', $id)->find();
            if ($orderWuliu == null) {
                return json(['status' => 0, 'mess' => '运单号数据不存在']);
            }
            if ($orderWuliu['has_edit'] == 1) {
                return json(['status' => 0, 'mess' => '运单号只能修改一次']);
            }
            if ($orderWuliu['ps_name'] == $ps_name && $orderWuliu['ps_num'] == $ps_num) {
                return json(['status' => 0, 'mess' => '数据无改动']);
            }
            Db::startTrans();
            Db::name('order_wuliu')
                ->where('order_id', $order['id'])
                ->update([
                    'ps_name'  => $ps_name,
                    'ps_num'   => $ps_num,
                    'has_edit' => 1,
                ]);
            $orderService = new OrderService();
            $result       = $orderService->addOrderWuliuLog(['id' => $orderWuliu['id'], 'ps_name' => $ps_name, 'ps_num' => $ps_num], session('suppliersh_id'), 'supplier', 1);
            if ($result == true) {
                Db::commit();
                return json(['status' => 1, 'mess' => '成功']);
            } else {
                // 回滚事务
                Db::rollback();
                return json(['status' => 0, 'mess' => '失败']);
            }

            return json(['status' => 1, 'mess' => '成功']);
        } else {
            //物流公司
            $logistics = Db::name('logistics')
                ->where('is_show', 1)
                ->order('sort', 'asc')
                ->select();
            $order_id  = input('id');

            $orderWuliu = Db::name('order_wuliu')->where('order_id', $order_id)->find();
            $this->assign('orderWuliu', $orderWuliu);

            $this->assign('logistics', $logistics);
            $this->assign('order_id', $order_id);
            return $this->fetch();
        }
    }

    public function export()
    {
        $data      = input('post.');
        $admin_id  = session('supplieradmin_id');
        $file_name = 'third_party_order_' . date('YmdHis') . '.csv';
        ExportService::checkTimeDifference($data);
        ExportService::createTask('exportThirdPartyOrder', $admin_id, $file_name, $data, 'bbcb');
        return json(['status' => 1, 'mess' => '操作成功']);
    }
}
