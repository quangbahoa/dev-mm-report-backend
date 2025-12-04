<?php

namespace app\admin\controller;

use app\Service\OrderService;
use think\Db;

class Order extends Common
{
    public function lst()
    {
        $shop_id = session('shop_id');

        $filter = input('filter');
        if (!$filter || !in_array($filter, [1, 2, 3, 4, 5, 6, 10])) {
            $filter = 10;
        }

        $where1            = [];
        $open_source_goods = get_config_value("open_source_goods");
        if ($open_source_goods == "0") {
            $where1['a.shop_id'] = $shop_id;
        }

        switch ($filter) {
            //待发货
            case 1:
                $where = ['a.state' => 1, 'a.fh_status' => 0, 'a.order_status' => 0];
                break;
            //已发货
            case 2:
                $where = ['a.state' => 1, 'a.fh_status' => 1, 'a.order_status' => 0];
                break;
            //已完成
            case 3:
                $where = ['a.state' => 1, 'a.fh_status' => 1, 'a.order_status' => 1];
                break;
            //待支付
            case 4:
                $where = ['a.state' => 0, 'a.fh_status' => 0, 'a.order_status' => 0];
                break;
            //已关闭
            case 5:
                $where = ['a.order_status' => 2];
                break;
            //已关闭
            case 6:
                $where = ['a.order_status' => 3];
                break;
            //全部
            case 10:
                $where = [];
                break;
        }
        if (input('order_number') != '') {
            $where['a.ordernumber'] = input('order_number');
        }

        $list = Db::name('order')->alias('a')
            ->field('a.*,b.user_name,b.phone,order_zong.order_number as zong_order_number')
            ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
            ->join('sp_order_zong order_zong','a.zong_id = order_zong.id','LEFT')
            ->where($where)->where($where1)
            ->where('a.supplier_id', 0);


        if (input('starttime') != '') {
            $list = $list->where('a.addtime', '>=', strtotime(input('starttime')));
        }
        if (input('endtime') != '') {
            $list = $list->where('a.addtime', '<', strtotime(input('endtime')));
        }


        $list = $list->order('a.addtime desc')
            ->paginate(25);
        $page = $list->appends(request()->param())->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }

        $this->assign('filter', $filter);
        $this->assign('pnum', $pnum);
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('list', $list);// 赋值数据集
        $this->assign([
            'order_number' => input('order_number'),
            'starttime'    => input('starttime'),
            'endtime'      => input('endtime'),
        ]);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }

    public function getcitylist()
    {
        if (request()->isPost()) {
            $pro_id = input('post.pro_id');
            if ($pro_id) {
                $cityres = Db::name('city')->where('pro_id', $pro_id)->field('id,city_name,zm')->order('sort asc')->select();
                if (empty($cityres)) {
                    $cityres = 0;
                }
                return $cityres;
            }
        }
    }

    public function getarealist()
    {
        if (request()->isPost()) {
            $city_id = input('post.city_id');
            if ($city_id) {
                $areares = Db::name('area')->where('city_id', $city_id)->field('id,area_name,zm')->order('sort asc')->select();
                if (empty($areares)) {
                    $areares = 0;
                }
                return $areares;
            }
        }
    }

    //订单详情
    public function info()
    {
        if (input('order_id')) {
            $shop_id  = session('shop_id');
            $order_id = input('order_id');

            $where1            = [];
            $open_source_goods = get_config_value("open_source_goods");
            if ($open_source_goods == "0") {
                $where1['a.shop_id'] = $shop_id;
            }

            // $orders = Db::name('order')->alias('a')
            //     ->field('a.*,b.user_name,b.phone,c.pro_name,d.city_name,p.area_name')
            //     ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
            //     ->join('sp_province c', 'a.pro_id = c.id', 'LEFT')
            //     ->join('sp_city d', 'a.city_id = d.id', 'LEFT')
            //     ->join('sp_area p', 'a.area_id = p.id', 'LEFT')
            //     ->where('a.id', $order_id)
            //     ->where($where1)
            //     ->find();
            $orders = Db::name('order')->alias('a')
                ->field('a.*,b.user_name,b.phone')
                ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
                ->where('a.id', $order_id)
                ->where($where1)
                ->find();
            
            if ($orders) {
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
                } elseif ($orders['order_status'] == 3) {
                    $orders['zhuangtai'] = 6;
                }

                if ($orders['order_type'] == 2) {
                    $pintuans  = Db::name('pintuan')->where('id', $orders['pin_id'])->field('id,pin_num,tuan_num,state,pin_status,timeout')->find();
                    $assembles = Db::name('order_assemble')->where('pin_id', $pintuans['id'])->where('order_id', $orders['id'])->find();
                } else {
                    $pintuans  = [];
                    $assembles = [];
                }
                $OrderService = new OrderService();
                $order_goodres = Db::name('order_goods')->where('order_id', $orders['id'])->select();
                foreach ($order_goodres as $k => $v) {
                    $order_goodres[$k]['dan_price'] = $v['price'] * $v['goods_num'];
                    $order_goodres[$k] = $OrderService->thumbUrlRow($order_goodres[$k]);
                }

                $wulius = Db::name('order_wuliu')->where('order_id', $order_id)->find();

                $psres = Db::name('logistics')->where('is_show', 1)->field('id,log_name')->order('sort asc')->select();

                if ($wulius) {
                    $log_name = Db::name('logistics')->where('id', $wulius['ps_id'])->value('log_name');
                    $this->assign('log_name', $log_name);
                } else {
                    $log_name = '';
                }
                if ($orders['coupon_str'] !== '') {
                    $orders['coupon_str'] = $OrderService->couponStr($orders['coupon_str']);
                }
                $this->assign('orders', $orders);
                $this->assign('pintuans', $pintuans);
                $this->assign('assembles', $assembles);
                $this->assign('order_goodres', $order_goodres);
                $this->assign('wulius', $wulius);
                $this->assign('psres', $psres);
                $this->assign('log_name', $log_name);
                return $this->fetch();
            } else {
                $this->error('订单信息错误');
            }
        } else {
            $this->error('缺少订单信息');
        }
    }

    //保存物流信息
    public function savewuliu()
    {
        if (request()->isPost()) {
            if (input('post.ps_id') && input('post.psnum') && input('post.order_id')) {
                $shop_id  = session('shop_id');
                $ps_id    = input('post.ps_id');
                $psnum    = input('post.psnum');
                $order_id = input('post.order_id');

                $where1            = [];
                $open_source_goods = get_config_value("open_source_goods");
                if ($open_source_goods == "0") {
                    $where1['a.shop_id'] = $shop_id;
                }

                $wuliu_infos = Db::name('order_wuliu')->where('psnum', $psnum)->find();
                if (!$wuliu_infos) {
                    $logs   = Db::name('logistics')->where('id', $ps_id)->find();
                    $orders = Db::name('order')->where('id', $order_id)->where($where1)->where('state', 1)->where('order_status', 0)->field('id')->find();
                    if ($logs) {
                        if ($orders) {
                            if ($orders['order_type'] == 2) {
                                $pintuans = Db::name('pintuan')->where('id', $orders['pin_id'])->where('state', 1)->where('pin_status', 1)->field('id')->find();
                                if (!$pintuans) {
                                    $value = ['status' => 0, 'mess' => '拼团未完成，保存失败'];
                                    return json($value);
                                }
                            }

                            $wulius = Db::name('order_wuliu')->where('order_id', $order_id)->find();
                            if ($wulius) {
                                $count = Db::name('order_wuliu')->update(['ps_id' => $ps_id, 'psnum' => $psnum, 'id' => $wulius['id']]);
                                if ($count !== false) {
                                    ys_admin_logs('保存订单物流信息', 'order_wuliu', $wulius['id']);
                                    $orderService = new OrderService();
                                    // 上面ps_id有bug
                                    //$result=$orderService->addOrderWuliuLog(['id' => $wulius['id'], 'ps_name' => $wulius['ps_name'], 'ps_num' => $psnum],  session('admin_id'),'system',1);
                                    $value = ['status' => 1, 'mess' => '保存成功'];
                                } else {
                                    $value = ['status' => 0, 'mess' => '保存失败'];
                                }
                            } else {
                                $lastId = Db::name('order_wuliu')->insertGetId(['ps_id' => $ps_id, 'psnum' => $psnum, 'order_id' => $order_id]);
                                if ($lastId) {
                                    ys_admin_logs('保存订单物流信息', 'order_wuliu', $lastId);
                                    // 上面ps_id有bug
                                    $orderService = new OrderService();
                                    //$result=$orderService->addOrderWuliuLog(['id' => $wulius['id'], 'ps_name' => $wulius['ps_name'], 'ps_num' => $psnum],  session('admin_id'),'system',0);
                                    $value = ['status' => 1, 'mess' => '保存成功'];
                                } else {
                                    $value = ['status' => 0, 'mess' => '保存失败'];
                                }
                            }
                        } else {
                            $value = ['status' => 0, 'mess' => '订单信息错误，保存失败'];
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
            if (input('post.order_id')) {
                $shop_id  = session('shop_id');
                $order_id = input('post.order_id');

                $where1            = [];
                $open_source_goods = get_config_value("open_source_goods");
                if ($open_source_goods == "0") {
                    $where1['a.shop_id'] = $shop_id;
                }

                $orders = Db::name('order')->where('id', $order_id)->where($where1)->where('state', 1)->where('fh_status', 0)->where('order_status', 0)->field('id,shouhou')->find();
                if ($orders) {
                    $ordouts = Db::name('order_timeout')->where('id', 1)->find();

                    if ($orders['order_type'] == 2) {
                        $pintuans = Db::name('pintuan')->where('id', $orders['pin_id'])->where('state', 1)->where('pin_status', 1)->field('id')->find();
                        if (!$pintuans) {
                            $value = ['status' => 0, 'mess' => '拼团未完成，发货失败'];
                            return json($value);
                        }
                    }

                    if ($orders['shouhou'] == 0) {
                        $order_goodres = Db::name('order_goods')->where('order_id', $orders['id'])->field('th_status')->select();
                        if ($order_goodres) {
                            foreach ($order_goodres as $v) {
                                if (in_array($v['th_status'], [1, 2, 3])) {
                                    $value = ['status' => 0, 'mess' => '订单存在商品在申请退款中，请处理后发货'];
                                    return json($value);
                                }
                            }
                            $wulius = Db::name('order_wuliu')->where('order_id', $order_id)->find();
                            if ($wulius) {
                                $zdsh_time = time() + $ordouts['zdqr_sh_time'] * 24 * 3600;
                                $count     = Db::name('order')->update(['fh_status' => 1, 'fh_time' => time(), 'zdsh_time' => $zdsh_time, 'id' => $order_id]);
                                if ($count > 0) {
                                    ys_admin_logs('订单发货', 'order', $order_id);
                                    $value = ['status' => 1, 'mess' => '发货成功'];
                                } else {
                                    $value = ['status' => 0, 'mess' => '发货失败'];
                                }
                            } else {
                                $value = ['status' => 0, 'mess' => '请先保存物流信息，发货失败'];
                            }
                        } else {
                            $value = ['status' => 0, 'mess' => '订单异常，发货失败'];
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

    public function payment()
    {
        if (request()->isPost()) {
            if (input('post.order_id')) {
                $shop_id  = session('shop_id');
                $order_id = input('post.order_id');

                $where1            = [];
                $open_source_goods = get_config_value("open_source_goods");
                if ($open_source_goods == "0") {
                    $where1['a.shop_id'] = $shop_id;
                }

                $orders      = Db::name('order')->where('id', $order_id)->where($where1)->where('state', 1)->where('user_dakuan_status', 0)->where('order_status', 3)->find();
                $orderGoodss = Db::name('order_goods')->where('order_id', $orders['id'])->find();
                if ($orders) {
                    // 启动事务
                    Db::startTrans();
                    try {
                        Db::name('order')->update(['user_dakuan_status' => 1, 'user_dakuan_time' => time(), 'id' => $order_id]);
                        //余额支付
                        if ($orders['zf_type'] == 3) {
                            $detailData     = [];
                            $shopDetailData = [];
                            //未发货退款包含运费，已发货不包含运费
                            if ($orders['state'] == 1 && $orders['fh_status'] == 0) {
                                $price = $orders['goods_price'] + $orders['freight'];
                            }
                            //未发货直接取消的订单将用户钱包明细的状态改为5，取消订单
                            if ($orders['order_status'] == 3 && $orders['fh_status'] == 0) {
                                $detailData['sr_type'] = 5;
                            } else {
                                $detailData['sr_type'] = 2;
                            }
                            //处理用户钱包及明细
                            $watId = Db::name('wallet')->where('user_id', $orders['user_id'])->value('id');

                            $detailData['de_type']    = 1;
                            $detailData['order_id']   = $orders['id'];
                            $detailData['price']      = $price;
                            $detailData['order_type'] = 4;
                            $detailData['user_id']    = $orders['user_id'];
                            $detailData['wat_id']     = $watId;
                            $detailData['time']       = time();

                            Db::name('detail')->insert($detailData);
                            Db::name('wallet')->where('user_id', $orders['user_id'])->setInc('price', $price);
                            //处理商户钱包及明细
                            $shopWatId = Db::name('shop_wallet')->where('shop_id', $orders['shop_id'])->value('id');

                            $shopDetailData['de_type']    = 2;
                            $shopDetailData['zc_type']    = 2;
                            $shopDetailData['price']      = $price;
                            $shopDetailData['order_type'] = 4;
                            $shopDetailData['order_id']   = $orders['id'];
                            $shopDetailData['shop_id']    = $orders['shop_id'];
                            $shopDetailData['wat_id']     = $shopWatId;
                            $shopDetailData['time']       = time();

                            Db::name('shop_detail')->insert($shopDetailData);
                            Db::name('shop_wallet')->where('shop_id', $orders['shop_id'])->setInc('price', $price);
                        }

                        //处理积分商品退还积分
                        if ($orderGoodss['hd_type'] == 2) {
                            Db::name('member')->where('id', $orders['user_id'])->setInc('integral', $orderGoodss['integral']);
                        }
                        // 提交事务
                        Db::commit();
                        $value = ['status' => 1, 'mess' => '打款成功'];
                    } catch (\Exception $e) {
                        // 回滚事务
                        Db::rollback();
                        echo $e->getMessage();
                        $value = ['status' => 0, 'mess' => '打款失败'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '找不到相关待发货订单，打款失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '缺少订单信息，打款失败'];
            }
            return json($value);
        }
    }

    public function delete()
    {
        if (input('id') && !is_array(input('id'))) {
            $shop_id = session('shop_id');
            $id      = input('id');

            $where1            = [];
            $open_source_goods = get_config_value("open_source_goods");
            if ($open_source_goods == "0") {
                $where1['a.shop_id'] = $shop_id;
            }

            $orders = Db::name('order')->where('id', $id)->where($where1)->where('state', 0)->where('order_status', 2)->field('id')->find();
            if ($orders) {
                // 启动事务
                Db::startTrans();
                try {
                    Db::name('order')->where('id', $id)->delete();
                    // 提交事务
                    Db::commit();
                    ys_admin_logs('删除订单', 'order', $id);
                    $value = ['status' => 1, 'mess' => '删除成功'];
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    $value = ['status' => 0, 'mess' => '删除失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '未关闭订单不可删除'];
            }
        } else {
            $value = ['status' => 0, 'mess' => '删除失败'];
        }
        return json($value);
    }
}
