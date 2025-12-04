<?php

namespace app\admin\controller;

use app\admin\controller\Common;
use app\Service\ExportService;
use app\Service\OrderService;
use TencentCloud\Dnspod\V20210323\DnspodClient;
use think\Db;

class OrderZong extends Common
{

    public function lst()
    {
        $filter = input('filter');
        if (!$filter || !in_array($filter, [1, 2, 3, 4])) {
            $filter = 1;
        }

        $where = [];
//    dump($filter);die;
        switch ($filter) {
            //已支付
            case 1:
                $where = ['a.state' => 1];
                break;
            //待支付
            case 2:
                $where = ['a.state' => 0];
                break;
            case 3:

                break;
            case 4:
                $where = ['a.state' => 1];
                break;
        }
        $list = Db::name('order_zong')->alias('a')
            ->join('order b', 'a.id = b.zong_id')
            ->join('shops c', 'b.shop_id = c.id')
            ->where($where)
            ->field('a.*,b.id order_id,b.total_price,c.shop_name,b.can_time,b.ordernumber')
            ->order('a.pay_time desc')
            ->paginate(25)
            ->each(function ($item, $k) {
                if ($item['dakuan_status'] == 1) {
                    $pice                   = db('shop_detail')->where(['order_id' => $item['order_id'], 'sr_type' => 1])->find();
                    $item['service_charge'] = $item['total_price'] - $pice['price'];
                }
                $item['zf_type'] = Db::name('pay_type')->where('id', $item['zf_type'])->value('pay_name');
                if ($item['pay_time'] <= 0) {
                    $item['pay_time'] = '';
                }
                if ($item['can_time'] <= 0) {
                    $item['can_time'] = '';
                }
                return $item;
            });
        $page = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }

        $this->assign('filter', $filter);
        $this->assign('pnum', $pnum);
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
            $shop_id  = session('shop_id');
            $order_id = input('id');
            $data     = Db::name('order_zong')->where('id', $order_id)->find();
            if ($data) {
                $orders            = Db::name('order')->alias('a')
                    ->join('sp_shops c', 'a.shop_id = c.id', 'LEFT')
                    ->field('a.*,c.shop_name')
                    ->where('a.zong_id', $order_id)
                    ->select();
                $member            = Db::name('member')->where('id', $data['user_id'])->find();
                $data['user_name'] = $member['user_name'];
                $data['phone']     = $member['phone'];
                $OrderService=new OrderService();
                foreach ($orders as $key => $value) {
                    $orders[$key]['goods'] = Db::name('order_goods')->where('order_id', $value['id'])->find();
                    $orders[$key]['goods'] = $OrderService->thumbUrlRow($orders[$key]['goods']);
                }
                $data['orders'] = $orders;
                $this->assign('data', $data);
                return $this->fetch();
            } else {
                $this->error('订单信息错误');
            }
        } else {
            $this->error('缺少订单信息');
        }
    }

    public function delete()
    {
        if (input('id') && !is_array(input('id'))) {
            $id     = input('id');
            $orders = Db::name('order_zong')->where('id', $id)->where('state', 0)->field('id')->find();
            if ($orders) {
                // 启动事务
                Db::startTrans();
                try {
                    Db::name('order_zong')->where('id', $id)->delete();
                    // 提交事务
                    Db::commit();
                    ys_admin_logs('删除总订单', 'order_zong', $id);
                    $value = ['status' => 1, 'mess' => '删除成功'];
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    $value = ['status' => 0, 'mess' => '删除失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '已支付订单不可删除'];
            }
        } else {
            $value = ['status' => 0, 'mess' => '删除失败'];
        }
        return json($value);
    }

    public function search()
    {
        if (input('keyword') != '') {
            cookie('zong_keyword', input('keyword'), 7200);
        } else {
            cookie('zong_keyword', null);
        }

        if (input('order_zt') != '') {
            cookie("zong_order_zt", input('order_zt'), 7200);
        }

        if (input('zf_type') != '') {
            cookie("zong_zf_type", input('zf_type'), 7200);
        }

        if (input('starttime') != '') {
            $zongstarttime = strtotime(input('starttime'));
            cookie('zongstarttime', $zongstarttime, 7200);
        }

        if (input('endtime') != '') {
            $zongendtime = strtotime(input('endtime'));
            cookie('zongendtime', $zongendtime, 7200);
        }

        $where = [];

        if (cookie('zong_keyword')) {
            $where['order_number'] = cookie('zong_keyword');
        }

        $nowtime = time();

        if (cookie('zong_order_zt') != '') {
            $order_zt = (int)cookie('zong_order_zt');

            if ($order_zt != 0) {
                switch ($order_zt) {
                    //已支付
                    case 1:
                        $where['state'] = 1;
                        break;
                    //待支付
                    case 2:
                        $where['state'] = 0;
                        break;
                }
            }
        }

        if (cookie('zong_zf_type') != '') {
            $zf_type = (int)cookie('zong_zf_type');
            if ($zf_type != 0) {
                switch ($zf_type) {
                    //微信支付
                    case 1:
                        $where['zf_type'] = 1;
                        break;
                    //支付宝支付
                    case 2:
                        $where['zf_type'] = 2;
                        break;
                    //余额支付
                    case 3:
                        $where['zf_type'] = 3;
                        break;
                    //银行卡支付
                    case 5:
                        $where['zf_type'] = 5;
                        break;
                    //USDTTRC20支付
                    case 6:
                        $where['zf_type'] = 6;
                        break;
                    //USDTERC20支付
                    case 7:
                        $where['zf_type'] = 7;
                        break;
                }
            }
        }

        if (cookie('zongendtime') && cookie('zongstarttime')) {
            $where['addtime'] = [['egt', cookie('zongstarttime')], ['lt', cookie('zongendtime')]];
        }

        if (cookie('zongstarttime') && !cookie('zongendtime')) {
            $where['addtime'] = ['egt', cookie('zongstarttime')];
        }

        if (cookie('zongendtime') && !cookie('zongstarttime')) {
            $where['addtime'] = ['lt', cookie('zongendtime')];
        }

        $list = Db::name('order_zong')
            ->where($where)
            ->order('pay_time desc')
            ->paginate(25)
            ->each(function ($item, $key) {
                $item['zf_type'] = Db::name('pay_type')->where('id', $item['zf_type'])->value('pay_name');
                return $item;
            });

        $page = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }

        $search = 1;

        if (cookie('zongstarttime')) {
            $this->assign('starttime', cookie('zongstarttime'));
        }

        if (cookie('zongendtime')) {
            $this->assign('endtime', cookie('zongendtime'));
        }

        if (cookie('zong_keyword')) {
            $this->assign('keyword', cookie('zong_keyword'));
        }

        if (cookie('zong_order_zt') != '') {
            $this->assign('order_zt', cookie('zong_order_zt'));
        }

        if (cookie('zong_zf_type') != '') {
            $this->assign('zf_type', cookie('zong_zf_type'));
        }

        $this->assign('search', $search);
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('filter', 3);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }

    public function export()
    {
        $data      = input('post.');
        $admin_id  = session('admin_id');
        $file_name = 'order_zong_' . date('YmdHis') . '.csv';

        ExportService::checkTimeDifference($data);

        ExportService::createTask('exportOrderZong', $admin_id, $file_name, $data);
        return json(['status' => 1, 'mess' => '操作成功']);
    }
}
