<?php

namespace app\shop\controller;

use app\Service\ExportService;
use app\Service\Notification\NotificationService;
use app\Service\OrderPayService;
use app\Service\OrderService;
use app\shop\controller\Common;
use think\Db;
use think\Log;
use function GuzzleHttp\Psr7\try_fopen;

class ShopOrder extends Common
{
    public function lst()
    {
        $shop_id = session('shopsh_id');

        $filter  = input('filter/d', 10, fn($val) => in_array($val, [1, 2, 3, 4, 5, 6, 10]) ? (int)$val : 10);
        $keyword = input('keyword/s', '', fn($val) => trim($val));
        $start   = input('start/s', '');
        $end     = input('end/s', '');

        $where = [];
        switch ($filter) {
            // 待支付
            case 1:
                $where = ['a.state' => 0, 'a.fh_status' => 0, 'a.order_status' => 0];
                break;
            //待发货
            case 2:
                $where = ['a.state' => 1, 'a.fh_status' => 0, 'a.order_status' => 0];
                break;
            //已发货
            case 3:
                $where = ['a.state' => 1, 'a.fh_status' => 1, 'a.order_status' => 0];
                break;
            //已完成
            case 4:
                $where = ['a.state' => 1, 'a.fh_status' => 1, 'a.order_status' => 1];
                break;
            //已取消
            case 5:
                $where = ['a.order_status' => 3];
                break;
            //全部
            case 10:
            default:
                break;
        }

        if ($keyword !== '') {
            $where['a.ordernumber'] = ['like', "%{$keyword}%"];
        }

        if ($start !== '') {
            $where['a.addtime'][] = ['>=', strtotime($start . ' 00:00:00')];
        }

        if ($end !== '') {
            $where['a.addtime'][] = ['<=', strtotime($end . ' 23:59:59')];
        }

        $list = Db::name('order')->alias('a')
            ->field('a.*,b.user_name,b.phone,c.ps_name,c.ps_num,c.has_edit')
            ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
            ->join('sp_order_wuliu c', 'a.id = c.order_id', 'LEFT')
            ->where('a.shop_id', $shop_id)
            ->where('shouhou', 0)
            ->where('a.supplier_id', '>', 0)
            ->where($where)
            ->order('a.addtime desc')
            ->paginate(25, false, ['query' => request()->param()])
            ->each(function ($item, $key) use ($shop_id) {
                if ($item['send_out'] > 0 && $item['send_out'] < time() && $item['fh_status'] == 0) {
                    $item['is_send_out'] = 1;
                }
                if ($item['invite_code']) {
                    $invite_member            = Db::name('member')->where(['recode' => $item['invite_code']])->find();
                    $item['invite_user_name'] = $invite_member['user_name'];
                }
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

    //订单详情
    public function info()
    {
        if (input('order_id')) {
            $shop_id  = session('shopsh_id');
            $order_id = input('order_id');
            $orders   = Db::name('order')->alias('a')
                ->field('a.*,b.user_name,b.phone,e.order_number')
                ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
                ->join('order_zong e', 'a.zong_id = e.id', 'LEFT')
                ->where('a.id', $order_id)
                ->where('a.shop_id', $shop_id)
                ->find();
            $orderService=new OrderService();
            if ($orders) {
                if ($orders['coupon_str'] !== '') {
                    $orders['coupon_str'] = (new OrderService())->couponStr($orders['coupon_str']);
                }

                // 支付方式
                $orders['pay_type_name'] = Db::name('pay_type')->where('id', $orders['zf_type'])->value('pay_name');

                if ($orders['state'] == 0 && $orders['fh_status'] == 0 && $orders['order_status'] == 0) {
                    $orders['zhuangtai'] = 1;
                } elseif ($orders['state'] == 1 && $orders['fh_status'] == 0 && $orders['order_status'] == 0) {
                    $orders['zhuangtai'] = 2;
                } elseif ($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 0) {
                    $orders['zhuangtai'] = 3;
                } elseif ($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 1) {
                    $orders['zhuangtai'] = 4;
                } elseif ($orders['order_status'] == 3) {
                    $orders['zhuangtai'] = 5;
                }

                $order_goodres = Db::name('order_goods')->where('order_id', $orders['id'])->select();
                foreach ($order_goodres as $k => $v) {
                    $order_goodres[$k]['dan_price'] = sprintf("%.2f", $v['price'] * $v['goods_num']);

                    $order_goodres[$k] = $orderService->thumbUrlRow($order_goodres[$k]);
//
//                    $order_goodres[$k]['thumb_url'] = url_format($order_goodres[$k]['thumb_url']);
//                    if(!empty($order_goodres[$k]['goods_attr_id'])){
//                        $v['goods_attr_id'] = str_replace("_", ",", $v['goods_attr_id']);
//                        $thumb= Db::name('goods_spec_item')->where('id','in',$v['goods_attr_id'])->whereNotNull('thumb')->value("thumb");
//                        $order_goodres[$k]['thumb_url']=$thumb;
//                    }
                }

                $wulius = Db::name('order_wuliu')->where('order_id', $order_id)->find();

                $this->assign('orders', $orders);
                $this->assign('order_goodres', $order_goodres);
                $this->assign('wulius', $wulius);
                return $this->fetch();
            } else {
                $this->error('订单信息错误');
            }
        } else {
            $this->error('缺少订单信息');
        }
    }

    //自营订单发货
    public function self_send()
    {
        if (request()->isAjax()) {
            $shop_id = session('shopsh_id');

            $id      = input('post.order_id');
            $ps_name = input('post.ps_name');
            $ps_num  = input('post.ps_num');

            $order = Db::name('order')
                ->where('id', $id)
                ->where('shop_id', $shop_id)
                ->find();

            if ((int)$order['is_show'] !== 1 || (int)$order['state'] !== 1 || (int)$order['order_status'] !== 0 || (int)$order['send_out'] < time()) {
                return json(['code' => 0, 'mess' => '订单信息错误']);
            }

            $order_config = Db::name('order_timeout')->where('id', 1)->find();

            $orderService = new OrderService();
            $result = $orderService->updateOrderAndNotify($order['id'], $ps_name, $ps_num, $order_config);
            return json($result);
        } else {
            //物流公司
            $logistics = Db::name('logistics')
                ->where('is_show', 1)
                ->order('sort', 'asc')
                ->select();
            $order_id  = input('id');
            $this->assign('logistics', $logistics);
            $this->assign('order_id', $order_id);
            return $this->fetch();
        }
    }

    public function exportAndSelfSend()
    {
        $shop_id = session('shopsh_id');
        $file             = request()->file('file');
        $file             = $file->getInfo();
        $fileTmpPath      = $file['tmp_name'];
        $fileType         = $file['type'];
        $allowedFileTypes = [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // .xlsx
            'application/vnd.ms-excel', // .xls
        ];

        if (!in_array($fileType, $allowedFileTypes)) {
            api_throw('The uploaded file format is not supported');
        }
        $spreadsheet = \PHPExcel_IOFactory::load($fileTmpPath);
        $worksheet   = $spreadsheet->getActiveSheet();
        $highestRow  = $worksheet->getHighestRow(); // 获取表格总行数

        if ($highestRow > 1000) {
            api_throw('The number of rows in the table cannot exceed 1000');
        }
        $rows         = $worksheet->toArray(null, true, true, true);
        $logistics    = Db::name('logistics')->order('sort', 'asc')->where('is_show', 1)->column('log_name');
        $orderService = new OrderService();
        $order_config = Db::name('order_timeout')->where('id', 1)->find();
        foreach ($rows as $item) {
            $order_code = $item['A'];
            $order      = Db::name('order')->where('ordernumber', $order_code)->find();
            if ($order == null) {
                continue;
            }
            if (!in_array($item['B'], $logistics)) {
                continue;
//                api_throw('The logistics company is not supported');
            }
            if ($order['state'] == 1 && $order['order_status'] == 0 && $order['is_send_out'] == 0) {
                if ($shop_id == $order['shop_id']){
                    $orderService->updateOrderAndNotify($order['id'], $item['B'], $item['C'], $order_config);
                }
            }
        }
        api_return();
    }

    public function downloadExcelTemplate()
    {
        $excel = new \PHPExcel();
        $sheet = $excel->setActiveSheetIndex(0); // 获取第一个工作表

        // 设置表头
        $sheet->setCellValue('A1', 'Order Number');
        $sheet->setCellValue('B1', 'Logistics Name');
        $sheet->setCellValue('C1', 'Tracking Number');

        $fileName = 'bulk_delivery_template.xlsx';

        // 设置文件下载头
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"{$fileName}\"");
        header('Cache-Control: max-age=0');

        // 创建 Writer，保存文件并输出
        $writer = \PHPExcel_IOFactory::createWriter($excel, 'Excel2007');
        $writer->save('php://output'); // 输出到浏览器
        exit;
    }

    public function export()
    {
        $shop_id  = session('shopsh_id');
        $fileName = 'shop_order_' . date('YmdHis') . '.csv';
        $data     = input('post.');

        $filter  = input('filter/d', 10, fn($val) => in_array($val, [1, 2, 3, 4, 5, 6, 10]) ? (int)$val : 10);

        switch ($filter) {
            // 待支付
            case 1:
                $where = ['order.state' => 0, 'order.fh_status' => 0, 'order.order_status' => 0];
                break;
            //待发货
            case 2:
                $where = ['order.state' => 1, 'order.fh_status' => 0, 'order.order_status' => 0];
                break;
            //已发货
            case 3:
                $where = ['order.state' => 1, 'order.fh_status' => 1, 'order.order_status' => 0];
                break;
            //已完成
            case 4:
                $where = ['order.state' => 1, 'order.fh_status' => 1, 'order.order_status' => 1];
                break;
            //已取消
            case 5:
                $where = ['order.order_status' => 3];
                break;
            //全部
            case 10:
            default:
                break;
        }

        if (isset($data['keyword']) && $data['keyword'] != '') {
            $where['order.ordernumber'] = $data['keyword'];
        }

        if (isset($data['shop_name']) && $data['shop_name'] != '') {
            $shop_id = Db::name('shops')->where(['shop_name' => ['like', '%' . $data['shop_name'] . '%']])->value('id');

            $where['order.shop_id'] = $shop_id;
        }

        if (isset($data['order_zt']) && $data['order_zt'] != 0) {
            switch ($data['order_zt']) {
                //待发货
                case 1:
                    $where['order.state']        = 1;
                    $where['order.fh_status']    = 0;
                    $where['order.order_status'] = 0;
                    break;
                //已发货
                case 2:
                    $where['order.state']        = 1;
                    $where['order.fh_status']    = 1;
                    $where['order.order_status'] = 0;
                    break;
                //已完成
                case 3:
                    $where['order.state']        = 1;
                    $where['order.fh_status']    = 1;
                    $where['order.order_status'] = 1;
                    break;
                //待支付
                case 4:
                    $where['order.state']        = 0;
                    $where['order.fh_status']    = 0;
                    $where['order.order_status'] = 0;
                    break;
                //已关闭
                case 5:
                    $where['order.order_status'] = 2;
                    break;
            }
        }

        if (isset($data['zf_type']) && $data['zf_type'] != '') {
            switch ($data['zf_type']) {
                //余额支付
                case 1:
                    $where['order.zf_type'] = 1;
                    break;
                case 2:
                    $where['order.zf_type'] = 2;
                    break;
                case 3:
                    $where['order.zf_type'] = 3;
                    break;
            }
        }
        $where['order.addtime'] = [['egt', strtotime($data['start'])], ['lt', strtotime($data['end'])]];

        $list = Db::name('order')
            ->alias('order')
            ->join('sp_order_wuliu shipping', 'order.id = shipping.order_id', 'LEFT')
            ->where('order.shop_id', $shop_id)
            ->where($where)
            ->where('order.shouhou', 0)
            ->where('supplier_id', '>', 0)
            ->order('order.id desc')
            ->field('order.id,order.addtime,order.ordernumber,shipping.ps_num,order.total_price,
            order.coupon_price,order.freight,order.order_status,order.state,order.contacts,
            order.telephone,order.province,order.city,order.area,order.address')
            ->select();


        header('Content-Type: text/csv');
        header('Content-Disposition: attachment;filename="'.$fileName.'"');


        $output = fopen('php://output', 'w');

        fwrite($output, "\xEF\xBB\xBF");

        fputcsv($output, ['创建时间', '订单号', '运单号', '产品+规格', 'SKU', '数量', '实际支付金额', '优惠券', '运费', '产品销售价', '订单状态', '买家姓名', '电话', '省', '市', '区', '详细地址']);


        foreach ($list as $item) {
            $status       = '';
            $order_status = [
                0 => '未确认收货',
                1 => '已确认收货',
                2 => '已关闭',
                3 => '已取消',
            ];
            $state        = [
                0 => '未支付',
                1 => '已支付',
            ];
            if ($item['state'] == 0) {
                $status = $state[$item['state']];
            } else {
                $status = $order_status[$item['order_status']];
            }

            $order_goods = Db::name('order_goods')
                ->alias('order_goods')
                ->join('sp_goods goods', 'order_goods.goods_id = goods.id', 'LEFT')
                ->field('order_goods.goods_attr_str,order_goods.goods_attr_id,goods.shop_price')
                ->where('order_id', $item['id'])->select();
            foreach ($order_goods as $value) {
                fputcsv($output, [
                    date('Y-m-d H:i:s', $item['addtime']),
                    $item['ordernumber'],
                    $item['ps_num'] . "\r",
                    $item['id'] . ' ' . $value['goods_attr_str'] . "\r",
                    $value['goods_attr_id'] . "\r",
                    $value['goods_num'],
                    $item['total_price'],
                    $item['coupon_price'],
                    $item['freight'],
                    $value['shop_price'],
                    $status,
                    $item['contacts'] . "\r",
                    $item['telephone'] . "\r",
                    $item['province'],
                    $item['city'],
                    $item['area'],
                    $item['address'] . "\r",
                ]);
            }
        }
        fclose($output);
        exit;
    }

    //修改运单号  只能改一次
    public function edit_send()
    {
        if (request()->isAjax()) {

            $shop_id = session('shopsh_id');

            $id      = input('post.order_id');
            $ps_name = input('post.ps_name');
            $ps_num  = input('post.ps_num');

            $order = Db::name('order')
                ->where('id', $id)
                ->where('shop_id', $shop_id)
                ->find();

            if ((int)$order['is_show'] !== 1 || (int)$order['state'] !== 1 || (int)$order['fh_status'] !== 1 || (int)$order['order_status'] !== 0) {
                return json(['status' => 0, 'mess' => '订单信息错误']);
            }
            $orderWuliu=Db::name('order_wuliu')->where('order_id', $id)->find();
            if($orderWuliu==null){
                return json(['status' => 0, 'mess' => '运单号数据不存在']);
            }
            if ($orderWuliu['has_edit'] == 1) {
                return json(['status' => 0, 'mess' => '运单号只能修改一次']);
            }

            if($orderWuliu['ps_name']==$ps_name && $orderWuliu['ps_num']==$ps_num){
                return json(['status' => 0, 'mess' => '数据无改动']);
            }


            Db::startTrans();
            Db::name('order_wuliu')
                ->where('order_id', $order['id'])
                ->update([
                    'ps_name' => $ps_name,
                    'ps_num'   => $ps_num,
                    'has_edit'=>1
                ]);

            $orderService = new OrderService();
            $result=$orderService->addOrderWuliuLog(['id' => $orderWuliu['id'], 'ps_name' => $ps_name, 'ps_num' => $ps_num], session('shopsh_id'),'seller',1, session('shopsh_name'));
            if($result==true){
                Db::commit();
                return json(['status' => 1, 'mess' => '成功']);
            }else{
                // 回滚事务
                Db::rollback();
                return json(['status' => 0, 'mess' => '失败']);
            }
        }else{
            //物流公司
            $logistics = Db::name('logistics')
                ->where('is_show', 1)
                ->order('sort', 'asc')
                ->select();
            $order_id  = input('id');


            $orderWuliu= Db::name('order_wuliu')->where('order_id',$order_id)->find();
            $this->assign('orderWuliu', $orderWuliu);

            $this->assign('logistics', $logistics);
            $this->assign('order_id', $order_id);
            return $this->fetch();
        }
    }


}
