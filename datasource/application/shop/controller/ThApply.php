<?php

namespace app\shop\controller;

use app\Service\MailService;
use app\shop\controller\Common;
use think\Db;

class ThApply extends Common
{
    public function lst()
    {
        $shop_id            = session('shopsh_id');
        $where['a.shop_id'] = ['=', $shop_id];

        $filter = input('filter/d', 10, fn($val) => in_array($val, [1, 2, 3, 4, 5, 6, 7, 8, 10]) ? (int) $val : 10);
        $keyword = input('keyword/s', '', fn($val) => trim($val));
        $status = input('status/d', 0);
        $start  = input('start/s', '');
        $end    = input('end/s', '');

        if ($filter < 10) {
            if ($filter == 8) {
                $where['a.apply_status'] = ['=', 2];
                $where['a.dcfh_status']  = ['=', 1];
            } else {
                $where['a.apply_status'] = ['=', $filter - 1];
            }
        }

        if ($keyword !== '') {
            $where['a.th_number'] = ['like', "%{$keyword}%"];
        }

        if ($status !== 0) {
            $where['a.status'] = ['=', $status];
        }

        if ($start !== '') {
            $where['a.apply_time'][] = ['>=', strtotime($start.' 00:00:00')];
        }

        if ($end !== '') {
            $where['a.apply_time'][] = ['<=', strtotime($end.' 23:59:59')];
        }

        $list = Db::name('th_apply')->alias('a')
            ->field('a.id,a.status,a.th_number,a.refund_price,a.apply_status,a.apply_time,a.dcfh_status,b.user_name,b.phone,order.supplier_id')
            ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
            ->join('sp_order order', 'a.order_id = order.id', 'LEFT')
            ->where($where)
            ->order('a.apply_time desc')
            ->paginate(25, false, ['query' => request()->param()])
            ->each(function ($v) {
                $v['filter'] = $v['apply_status'] + 1;
                if ($v['apply_status'] == 2 && $v['dcfh_status'] == 1) {
                    $v['filter'] = 8;
                }
                if ($v['supplier_id'] == 0){
                    $v['user_name'] = mb_substr($v['user_name'], 0, 1).'***'.mb_substr($v['user_name'], -1);
                    $v['phone'] = mb_substr($v['phone'], 0, 1).'******'.mb_substr($v['phone'], -1);
                }
                return $v;
            });

        $this->assign('filter', $filter);
        $this->assign('status', $status);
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
        if (input('th_id')) {
            $shop_id = session('shopsh_id');
            $th_id   = input('th_id');
            $applys  = Db::name('th_apply')->alias('a')
                ->field('a.*,b.user_name,b.phone')
                ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
                ->where('a.id', $th_id)
                ->where('a.shop_id', $shop_id)
                ->find();
            if ($applys) {
                $tuiwulius = [];
                if (in_array($applys['thfw_id'], [2, 3]) && $applys['dcfh_status'] == 1) {
                    $tuiwulius = Db::name('tui_wuliu')->where('th_id', $applys['id'])->find();
                }
                $wulius = [];
                if ($applys['thfw_id'] == 3 && $applys['dcfh_status'] == 1 && $applys['sh_status'] == 1) {
                    $wulius = Db::name('huan_wuliu')->alias('a')->field('a.*,b.log_name,b.telephone')->join('sp_logistics b', 'a.ps_id = b.id', 'LEFT')->where('a.th_id', $th_id)->find();
                }
                $order_goods = Db::name('order_goods')->where('id', $applys['orgoods_id'])->find();
                $thpicres    = Db::name('thapply_pic')->where('th_id', $th_id)->select();
                $psres       = Db::name('logistics')->where('is_show', 1)->field('id,log_name')->order('sort asc')->select();

                $applys['filter'] = $applys['apply_status'];
                if ($applys['dcfh_status'] == 1) {
                    $applys['filter']    = 7;
                    $applys['tui_wuliu'] = Db::name('tui_wuliu')->where('th_id', $applys['id'])->find();
                }

                $orders = Db::name('order')->alias('a')
                    ->field('a.*,b.user_name,b.phone')
                    ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
                    ->where('a.id', $applys['order_id'])
                    ->where('a.shop_id', $shop_id)
                    ->find();
                if ($orders['state'] == 1 && $orders['fh_status'] == 0 && $orders['order_status'] == 0) {
                    $orders['zhuangtai'] = 1;
                } elseif ($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 0) {
                    $orders['zhuangtai'] = 2;
                } elseif ($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 1) {
                    $orders['zhuangtai'] = 3;
                } elseif ($orders['state'] == 0 && $orders['fh_status'] == 0 && $orders['order_status'] == 0) {
                    $orders['zhuangtai'] = 4;
                } elseif ($orders['order_status'] == 2) {
                    $orders['zhuangtai'] = 5;
                }



                $orders['user_name'] = mb_substr($orders['user_name'], 0, 1).'***'.mb_substr($orders['user_name'], -1);
                $orders['phone'] = mb_substr($orders['phone'], 0, 1).'******'.mb_substr($orders['phone'], -1);
                $applys['user_name'] = mb_substr($applys['user_name'], 0, 1).'***'.mb_substr($applys['user_name'], -1);
                $applys['phone'] = mb_substr($applys['phone'], 0, 1).'******'.mb_substr($applys['phone'], -1);
                $this->assign('applys', $applys);
                $this->assign('tuiwulius', $tuiwulius);
                $this->assign('order_goods', $order_goods);
                $this->assign('thpicres', $thpicres);
                $this->assign('wulius', $wulius);
                $this->assign('psres', $psres);
                $this->assign('orders', $orders);
                return $this->fetch();
            } else {
                $this->error('订单信息错误');
            }
        } else {
            $this->error('缺少订单信息');
        }
    }

    //商家审核退换申请
    public function checkedOldDelete()
    {
        if (request()->isPost()) {
            if (input('post.th_id')) {
                if (input('post.apply_status') && in_array(input('post.apply_status'), [1, 2])) {
                    $shop_id      = session('shopsh_id');
                    $th_id        = input('post.th_id');
                    $apply_status = input('post.apply_status');
                    $applys       = Db::name('th_apply')->where(['id' => $th_id, 'shop_id' => $shop_id, 'apply_status' => 0])->find();
                    if ($applys) {
                        $time = time();
                        switch ($apply_status) {
                            case 1:
                                // 启动事务
                                Db::startTrans();
                                try {
                                    $user = Db::name('member')->where('id', $applys['user_id'])->find();
                                    if ($applys['status'] == 1) {//仅退款
                                        if ($applys['supplier_id'] > 0) {//自营订单
                                            //增加用户余额
                                            Db::name('member')
                                                ->where('id', $applys['user_id'])
                                                ->setInc('balance', $applys['refund_price']);

                                            //增加用户余额记录
                                            Db::name('balance_record')->insert([
                                                'create_time' => $time,
                                                'uid'         => $applys['user_id'],
                                                'amount'      => $applys['refund_price'],
                                                'old_balance' => $user['balance'],
                                                'new_balance' => $user['balance'] + $applys['refund_price'],
                                                'status'      => 1,
                                                'type'        => 2,
                                                'table'       => 'th_apply',
                                                'table_id'    => $th_id,
                                            ]);

                                            //更改退款订单状态
                                            Db::name('th_apply')->where('id', $th_id)->update([
                                                'apply_status'  => 4,
                                                'agree_time'    => $time,
                                                'com_time'      => $time,
                                                'dakuan_status' => 1,
                                                'dakuan_time'   => $time,
                                            ]);

                                            //更改订单商品状态
                                            Db::name('order_goods')
                                                ->where('order_id', $applys['order_id'])
                                                ->update(['th_status' => 6]);
                                        } else {//采购订单
                                            //更改退款订单状态
                                            Db::name('th_apply')->where('id', $th_id)->update([
                                                'apply_status' => 6,
                                                'agree_time'   => time(),
                                            ]);

                                            //更改订单商品状态
                                            Db::name('order_goods')
                                                ->where('order_id', $applys['order_id'])
                                                ->update(['th_status' => 3]);
                                        }
                                    } else {//退货退款
                                        if ($applys['supplier_id'] > 0) {//自营订单
                                            //更改退款订单状态
                                            Db::name('th_apply')->where('id', $th_id)->update([
                                                'apply_status' => 2,
                                                'agree_time'   => time(),
                                            ]);

                                            //更改订单商品状态
                                            Db::name('order_goods')
                                                ->where('order_id', $applys['order_id'])
                                                ->update(['th_status' => 5]);
                                        } else {//采购订单
                                            //更改退款订单状态
                                            Db::name('th_apply')->where('id', $th_id)->update([
                                                'apply_status' => 6,
                                                'agree_time'   => time(),
                                            ]);

                                            //更改订单商品状态
                                            Db::name('order_goods')
                                                ->where('order_id', $applys['order_id'])
                                                ->update(['th_status' => 3]);
                                        }
                                    }
                                    // 提交事务
                                    Db::commit();
                                    $value = ['status' => 1, 'mess' => '操作成功'];
                                } catch (\Exception $e) {
                                    // 回滚事务
                                    Db::rollback();
                                    $value = ['status' => 0, 'mess' => '操作失败'];
                                }
                                break;
                            case 2:
                                if (input('post.refuse_reason')) {
                                    $refude_reason = input('post.refuse_reason');
                                    // 启动事务
                                    Db::startTrans();
                                    try {
                                        //更改退款订单状态
                                        Db::name('th_apply')->where('id', $th_id)->update([
                                            'apply_status'  => 3,
                                            'refuse_time'   => $time,
                                            'refuse_reason' => $refude_reason,
                                            'refuse_image'  => input('post.refuse_image'),
                                        ]);
                                        //更改订单商品状态
                                        Db::name('order_goods')
                                            ->where('order_id', $applys['order_id'])
                                            ->update(['th_status' => 2]);
                                        // 提交事务
                                        Db::commit();
                                        $value = ['status' => 1, 'mess' => '操作成功'];
                                    } catch (\Exception $e) {
                                        // 回滚事务
                                        Db::rollback();
                                        $value = ['status' => 0, 'mess' => '操作失败'];
                                    }
                                } else {
                                    $value = ['status' => 0, 'mess' => '请填写拒绝原因'];
                                    return json($value);
                                }
                                break;
                        }
                    } else {
                        $value = ['status' => 0, 'mess' => '退换申请信息错误，操作失败'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '请选择同意或拒绝'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '缺少退换申请信息，操作失败'];
            }
            return json($value);
        }
    }

    public function checked()
    {
        if (!request()->isPost()) {
            api_throw('The method is not allowed');
        }

        $th_id = input('post.th_id');
        $apply_status = input('post.apply_status');

        if (!$th_id) {
            return json(['status' => 0, 'mess' => '缺少退换申请信息，操作失败']);
        }

        if (!$apply_status || !in_array($apply_status, [1, 2])) {
            return json(['status' => 0, 'mess' => '请选择同意或拒绝']);
        }

        $shop_id = session('shopsh_id');
        $applys = Db::name('th_apply')->where(['id' => $th_id, 'shop_id' => $shop_id, 'apply_status' => 0])->find();

        if (!$applys) {
            return json(['status' => 0, 'mess' => '退换申请信息错误，操作失败']);
        }

        $time = time();
        Db::startTrans();

        try {
            $user = Db::name('member')->where('id', $applys['user_id'])->find();

            if ($apply_status == 1) {
                // 处理同意申请
                if ($applys['status'] == 1) { // 仅退款
                    if ($applys['supplier_id'] > 0) { // 自营订单, 直接退
                        $order = Db::name('order')->where('id', $applys['order_id'])->find();
                        if ($order['zf_type'] != 3){
                            //判断不是cod才退款到钱包
                            Db::name('member')->where('id', $applys['user_id'])->setInc('balance', $applys['refund_price']);
                            Db::name('balance_record')->insert([
                                'create_time' => $time,
                                'uid'         => $applys['user_id'],
                                'amount'      => $applys['refund_price'],
                                'old_balance' => $user['balance'],
                                'new_balance' => $user['balance'] + $applys['refund_price'],
                                'status'      => 1,
                                'type'        => 2,
                                'table'       => 'th_apply',
                                'table_id'    => $th_id,
                            ]);
                        }

                        Db::name('th_apply')->where('id', $th_id)->update([
                            'apply_status'  => 4,
                            'agree_time'    => $time,
                            'com_time'      => $time,
                            'dakuan_status' => 1,
                            'dakuan_time'   => $time,
                        ]);
                        Db::name('order_goods')->where('order_id', $applys['order_id'])->update(['th_status' => 6]);
                        //发送邮件给用户
                        MailService::userSaleAfter($applys, $order['ordernumber'], $apply_status);
                    } else { // 采购订单
                        Db::name('th_apply')->where('id', $th_id)->update([
                            'apply_status' => 6,
                            'agree_time'   => $time,
                            'is_to_admin' => 1
                        ]);
                        Db::name('order_goods')->where('order_id', $applys['order_id'])->update(['th_status' => 3]);
                    }
                } else { // 退货退款
                    if ($applys['supplier_id'] > 0) { // 自营订单
                        Db::name('th_apply')->where('id', $th_id)->update([
                            'apply_status' => 2,
                            'agree_time'   => $time,
                        ]);
                        Db::name('order_goods')->where('order_id', $applys['order_id'])->update(['th_status' => 5]);
                    } else { // 采购订单
                        Db::name('th_apply')->where('id', $th_id)->update([
                            'apply_status' => 6,
                            'agree_time'   => $time,
                            'is_to_admin' => 1
                        ]);
                        Db::name('order_goods')->where('order_id', $applys['order_id'])->update(['th_status' => 3]);
                    }
                }
            } else {
                // 处理拒绝申请
                $refuse_reason = input('post.refuse_reason');
                if (!$refuse_reason) {
                    return json(['status' => 0, 'mess' => '请填写拒绝原因']);
                }
                Db::name('th_apply')->where('id', $th_id)->update([
                    'apply_status'  => 3,
                    'refuse_time'   => $time,
                    'refuse_reason' => $refuse_reason,
                    'refuse_image'  => input('post.refuse_image'),
                ]);
                Db::name('order_goods')->where('order_id', $applys['order_id'])->update(['th_status' => 2]);
                $order = Db::name('order')->where('id', $applys['order_id'])->find();
                $applys['refuse_reason'] = $refuse_reason;
                MailService::userSaleAfter($applys, $order['ordernumber'], $apply_status);
            }

            Db::commit();
            return json(['status' => 1, 'mess' => '操作成功']);
        } catch (\Exception $e) {
            Db::rollback();
            return json(['status' => 0, 'mess' => '操作失败']);
        }
    }


    //商家确认收货
    public function qrshouhuo()
    {
        if (request()->isPost()) {
            if (input('post.th_id')) {
                $shop_id = session('shopsh_id');
                $th_id   = input('post.th_id');
                $applys  = Db::name('th_apply')
                    ->where('id', $th_id)
                    ->where('shop_id', $shop_id)
                    ->where('status', 2)
//                    ->where('apply_status', 2)
                    ->where('dcfh_status', 1)
                    ->where('sh_status', 0)
                    ->find();
                if (!$applys || $applys['supplier_id'] == 0) {
                    $value = ['status' => 0, 'mess' => '缺少退换申请信息，操作失败'];
                    return json($value);
                }
                if ($applys) {
                    $ordouts = Db::name('order_timeout')->where('id', 1)->find();
                    if ($applys['status'] == 2) {
                        $shoptui_timeout = time() + $ordouts['shoptui_timeout'] * 24 * 3600;
                        $count           = Db::name('th_apply')->update([
                            'apply_status'    => 1,
                            'sh_status'       => 1,
                            'sh_time'         => time(),
                            'shoptui_timeout' => $shoptui_timeout,
                            'id'              => $th_id,
                        ]);
                    } elseif ($applys['status'] == 3) {
                        $count = Db::name('th_apply')->update(['sh_status' => 1, 'sh_time' => time(), 'id' => $th_id]);
                    }
                    if ($count > 0) {
                        $value = ['status' => 1, 'mess' => '收货成功'];
                    } else {
                        $value = ['status' => 0, 'mess' => '收货失败'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '退换申请信息错误，操作失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '缺少退换申请信息，操作失败'];
            }
            return json($value);
        }
    }

    //商家完成退换申请
    public function complete()
    {
        if (request()->isPost()) {
            if (input('post.th_id')) {
                $shop_id = session('shopsh_id');
                $th_id   = input('post.th_id');
                $applys  = Db::name('th_apply')->where(function ($query) use ($th_id, $shop_id) {
                    $query->where('id', $th_id)->where('shop_id', $shop_id)->where('status', 2)->where('apply_status', 1)->where('shoptui_timeout', 'gt', time());
                })->whereOr(function ($query) use ($th_id, $shop_id) {
                    $query->where('id', $th_id)->where('shop_id', $shop_id)->where('status', 2)->where('apply_status', 1)->where('dcfh_status', 1)->where('sh_status', 1)->where('shoptui_timeout', 'gt', time());
                })->find();
                if ($applys) {
                    $ordouts = Db::name('order_timeout')->where('id', 1)->find();
                    $orgoods = Db::name('order_goods')->where('id', $applys['orgoods_id'])->field('goods_id,goods_attr_id')->find();
                    if ($orgoods) {
                        // 启动事务
                        Db::startTrans();
                        try {
                            Db::name('th_apply')->update(['apply_status' => 3, 'com_time' => time(), 'id' => $th_id]);
                            $ordergoods = Db::name('order_goods')
                                ->where('id', 'neq', $applys['orgoods_id'])
                                ->where('order_id', $applys['order_id'])
                                ->where('th_status', 'in', '0,1,2,3,5,6,7,8')
                                ->field('id')
                                ->find();
                            if (!$ordergoods) {
                                Db::name('order_goods')->update(['th_status' => 4, 'id' => $applys['orgoods_id']]);
                                $orders = Db::name('order')->where('id', $applys['order_id'])->find();
                                if ($orders) {
                                    Db::name('order')->where('id', $applys['order_id'])->update(['order_status' => 2, 'shouhou' => 0, 'can_time' => time()]);
//                                    if($orders['coupon_id']){
//                                        Db::name('member_coupon')->where('user_id',$orders['user_id'])->where('coupon_id',$orders['coupon_id'])->where('is_sy',1)->where('shop_id',$orders['shop_id'])->update(array('is_sy'=>0));
//                                    }
                                }
                            } else {
                                $ordergoodres = Db::name('order_goods')
                                    ->where('id', 'neq', $applys['orgoods_id'])
                                    ->where('order_id', $applys['order_id'])
                                    ->where('th_status', 'in', '1,2,3,5,6,7')
                                    ->field('id')
                                    ->find();
                                Db::name('order_goods')->update(['th_status' => 4, 'id' => $applys['orgoods_id']]);
                                if ($ordergoodres) {
                                    $shouhou = 1;
                                } else {
                                    $shouhou = 0;
                                }
                                if ($shouhou == 0) {
                                    $orders = Db::name('order')->where('id', $applys['order_id'])->find();
                                    if ($orders) {
                                        $zdsh_time = time() + $ordouts['zdqr_sh_time'] * 24 * 3600;
                                        Db::name('order')->where('id', $applys['order_id'])->update(['shouhou' => 0, 'zdsh_time' => $zdsh_time]);
                                    }
                                }
                            }
                            //余额支付
                            if ($orders['zf_type'] != 3) {
                                //处理用户钱包及明细
                                //将订单金额退还到会员的余额
                                $memberInfo = Db::name('member')->where(['id' => $orders['user_id']])->find();
                                Db::name('balance_record')->insert([
                                    'create_time' => time(),
                                    'uid'         => $memberInfo['id'],
                                    'amount'      => $orders['total_price'],
                                    'old_balance' => $memberInfo['balance'],
                                    'new_balance' => $memberInfo['balance'] + $orders['total_price'],
                                    'status'      => 1,
                                    'type'        => 2,
                                    'table'       => 'th_apply',
                                    'table_id'    => $th_id,
                                ]);
                                Db::name('member')->where(['id' => $orders['user_id']])->update(['balance' => $memberInfo['balance'] + $orders['total_price']]);

                            }
                            //更改订单商品状态
                            Db::name('order_goods')->where('id', $applys['orgoods_id'])->update(['th_status' => 6]);
                            Db::name('th_apply')->where('id', $applys['id'])->update(['apply_status' => 4]);
                            // 提交事务
                            Db::commit();
                            $value = ['status' => 1, 'mess' => '确认完成成功'];
                        } catch (\Exception $e) {
                            // 回滚事务
                            Db::rollback();
                            $value = ['status' => 0, 'mess' => '操作失败'];
                        }
                    } else {
                        $value = ['status' => 0, 'mess' => '找不到相关退换商品'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '退换申请信息错误，操作失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '缺少退换申请信息，操作失败'];
            }
            return json($value);
        }
    }

    //保存物流信息
    public function savewuliu()
    {
        if (request()->isPost()) {
            if (input('post.ps_id') && input('post.psnum') && input('post.th_id')) {
                $shop_id     = session('shopsh_id');
                $ps_id       = input('post.ps_id');
                $psnum       = input('post.psnum');
                $th_id       = input('post.th_id');
                $wuliu_infos = Db::name('huan_wuliu')->where('psnum', $psnum)->find();
                if (!$wuliu_infos) {
                    $logs   = Db::name('logistics')->where('id', $ps_id)->find();
                    $applys = Db::name('th_apply')->where('id', $th_id)->where('shop_id', $shop_id)->where('thfw_id', 3)->where('apply_status', 1)->where('dcfh_status', 1)->where('sh_status', 1)->field('id')->find();
                    if ($logs) {
                        if ($applys) {
                            $wulius = Db::name('huan_wuliu')->where('th_id', $th_id)->find();
                            if ($wulius) {
                                $count = Db::name('huan_wuliu')->update(['ps_id' => $ps_id, 'psnum' => $psnum, 'id' => $wulius['id']]);
                                if ($count !== false) {
                                    $value = ['status' => 1, 'mess' => '保存成功'];
                                } else {
                                    $value = ['status' => 0, 'mess' => '保存失败'];
                                }
                            } else {
                                $lastId = Db::name('huan_wuliu')->insertGetId(['ps_id' => $ps_id, 'psnum' => $psnum, 'th_id' => $th_id]);
                                if ($lastId) {
                                    $value = ['status' => 1, 'mess' => '保存成功'];
                                } else {
                                    $value = ['status' => 0, 'mess' => '保存失败'];
                                }
                            }
                        } else {
                            $value = ['status' => 0, 'mess' => '退换申请信息错误，保存失败'];
                        }
                    } else {
                        $value = ['status' => 0, 'mess' => '物流信息错误，保存失败'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '运单号已存在'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '请完善物流信息，保存失败'];
            }
            return json($value);
        }
    }

    public function fachu()
    {
        if (request()->isPost()) {
            if (input('post.th_id')) {
                $shop_id = session('shopsh_id');
                $th_id   = input('post.th_id');
                $applys  = Db::name('th_apply')->where('id', $th_id)->where('shop_id', $shop_id)->where('thfw_id', 3)->where('apply_status', 1)->where('dcfh_status', 1)->where('sh_status', 1)->where('fh_status', 0)->field('id')->find();
                if ($applys) {
                    $ordouts = Db::name('order_timeout')->where('id', 1)->find();

                    $wulius = Db::name('huan_wuliu')->where('th_id', $th_id)->find();
                    if ($wulius) {
                        $yhshou_timeout = time() + $ordouts['yhshou_timeout'] * 24 * 3600;
                        $count          = Db::name('th_apply')->update(['fh_status' => 1, 'fh_time' => time(), 'yhshou_timeout' => $yhshou_timeout, 'id' => $th_id]);
                        if ($count > 0) {
                            $value = ['status' => 1, 'mess' => '发货成功'];
                        } else {
                            $value = ['status' => 0, 'mess' => '发货失败'];
                        }
                    } else {
                        $value = ['status' => 0, 'mess' => '请先保存物流信息，发货失败'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '找不到相关退换申请，发货失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '缺少订单信息，发货失败'];
            }
            return json($value);
        }
    }

    public function search()
    {
        $shop_id = session('shopsh_id');

        if (input('post.keyword') != '') {
            cookie('shopth_keyword', input('post.keyword'), 7200);
        } else {
            cookie('shopth_keyword', null);
        }

        if (input('post.thfw_id') != '') {
            cookie("shopthfw_id", input('post.thfw_id'), 7200);
        }

        if (input('post.th_status') != '') {
            cookie("shopth_status", input('post.th_status'), 7200);
        }

        if (input('post.starttime') != '') {
            $shopthstarttime = strtotime(input('post.starttime'));
            cookie('shopthstarttime', $shopthstarttime, 7200);
        }

        if (input('post.endtime') != '') {
            $shopthendtime = strtotime(input('post.endtime'));
            cookie('shopthendtime', $shopthendtime, 7200);
        }

        $where              = [];
        $where['a.shop_id'] = $shop_id;

        if (cookie('shopthfw_id') != '') {
            $thfw_id = (int)cookie('shopthfw_id');
            if ($thfw_id != 0) {
                switch ($thfw_id) {
                    //仅退款
                    case 1:
                        $where['a.thfw_id'] = 1;
                        break;
                    //退货退款
                    case 2:
                        $where['a.thfw_id'] = 2;
                        break;
                    //换货
                    case 3:
                        $where['a.thfw_id'] = 3;
                        break;
                }
            }
        }

        if (cookie('shopth_status') != '') {
            $th_status = cookie('shopth_status');
            if ($th_status != 0) {
                switch ($th_status) {
                    //待平台审核
                    case 1:
                        $where['a.apply_status'] = 0;
                        break;
                    //平台已同意
                    case 2:
                        $where['a.apply_status'] = 1;
                        break;
                    //平台已拒绝
                    case 3:
                        $where['a.apply_status'] = 2;
                        break;
                    //已完成
                    case 5:
                        $where['a.apply_status'] = 3;
                        break;
                    //用户已撤销
                    case 4:
                        $where['a.apply_status'] = 4;
                        break;
                }
            }
        }

        if (cookie('shopthendtime') && cookie('shopthstarttime')) {
            $where['a.apply_time'] = [['egt', cookie('shopthstarttime')], ['lt', cookie('shopthendtime')]];
        }

        if (cookie('shopthstarttime') && !cookie('shopthendtime')) {
            $where['a.apply_time'] = ['egt', cookie('shopthstarttime')];
        }

        if (cookie('shopthendtime') && !cookie('shopthstarttime')) {
            $where['a.apply_time'] = ['lt', cookie('shopthendtime')];
        }

        if (cookie('shopth_keyword')) {
            $keyword              = cookie('shopth_keyword');
            $where['a.th_number'] = ['like', "%{$keyword}%"];
        }
        $list = Db::name('th_apply')->alias('a')->field('a.id,a.th_number,a.tui_price,apply_status,apply_time,b.user_name,b.phone,c.cate_name')->join('sp_member b', 'a.user_id = b.id', 'LEFT')->join('sp_thcate c', 'a.thfw_id = c.id', 'LEFT')->where($where)->order('a.apply_time desc')->paginate(25);
        $page = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }

        $search = 1;

        if (cookie('shopthstarttime')) {
            $this->assign('starttime', cookie('shopthstarttime'));
        }

        if (cookie('shopthendtime')) {
            $this->assign('endtime', cookie('shopthendtime'));
        }

        if (cookie('shopth_keyword')) {
            $this->assign('keyword', cookie('shopth_keyword'));
        }

        if (cookie('shopth_status') != '') {
            $this->assign('th_status', cookie('shopth_status'));
        }

        if (cookie('shopthfw_id') != '') {
            $this->assign('thfw_id', cookie('shopthfw_id'));
        }

        $this->assign('search', $search);
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('filter', 10);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }

    //商家拒绝退款
    public function sellerRefuse()
    {
        if (!request()->isPost()) {
            api_throw('The method is not allowed');
        }
        $reason  = input('post.reason');
        $th_id   = input('post.th_id');
        $time    = time();
        $shop_id = session('shopsh_id');
        $apply   = Db::name('th_apply')->where(['id' => $th_id, 'shop_id' => $shop_id])->find();

        if ($reason == null) {
            api_throw('请输入拒绝原因');
        }
        if ($apply == null) {
            api_throw('缺少退换申请信息，操作失败');
        }
        if ($apply['supplier_id'] == 0 && $apply['apply_status'] == 1){
            api_throw('操作失败');
        }

        Db::startTrans();
        try {
            //更改退款订单状态
            Db::name('th_apply')->where('id', $th_id)->update([
                'apply_status'  => 3,
                'refuse_time'   => $time,
                'refuse_reason' => $reason,
                'refuse_image'  => input('post.refuse_image'),
            ]);
            //更改订单商品状态
            Db::name('order_goods')
                ->where('order_id', $apply['order_id'])
                ->update(['th_status' => 2]);
            // 提交事务
            Db::commit();
            api_return('操作成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            api_throw('操作失败'.$e->getMessage());
        }
    }
}
