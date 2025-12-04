<?php
namespace app\shop\controller;
use app\Service\ShopWalletService;
use app\shop\controller\Common;
use think\Db;

class ShopDetail extends Common{
    public function lst(){
        $shop_id = session('shopsh_id');

        $filter  = input('filter/d', 3, fn($val) => in_array($val, [1, 2, 3, 4]) ? (int) $val : 3);
        $start_time   = input('starttime/s', '');
        $end_time     = input('endtime/s', '');
        $de_zt   = input('de_zt/d', 0, fn($val) => in_array($val, [1, 2]) ? (int) $val : 0);
        $where = [];

        switch ($filter) {
            case 1: // 收入
            case 2: // 支出
                $where['de_type'] = (int)$filter;
                break;
            case 4: // 申请发货扣款
                $where['de_type'] = 2;
                $where['zc_type'] = 2;
                break;
            case 3:
                break;
        }

        if ($start_time !== '') {
            $where['time'][] = ['>=', strtotime($start_time.' 00:00:00')];
        }

        if ($end_time !== '') {
            $where['time'][] = ['<=', strtotime($end_time.' 23:59:59')];
        }

        if ($de_zt !== 0) {
            switch ($de_zt) {
                //收入
                case 1:
                    $where['de_type'] = 1;
                    break;
                //支出
                case 2:
                    $where['de_type'] = 2;
                    break;
            }
        }

        $list = Db::name('shop_detail')
            ->where('shop_id', $shop_id)
            ->where($where)
            ->order('id desc')
            ->paginate(10, false, ['query' => request()->param()])
            ->each(function ($item) {
                if (in_array($item['order_type'], [1, 6]) && $item['sr_type'] == 1) {
                    $pice                   = db('order')->where('id', $item['order_id'])->value('total_price');
                    $item['service_charge'] = sprintf("%.2f", $pice - $item['price']);
                }

                if ($item['table'] && $item['table_id'] && $item['source'] == '') {
                    $table_data = Db::name($item['table'])->where('id', $item['table_id'])->find();

                    $item['original_order_number'] = '';
                    switch ($item['table']) {
                        case 'commission_shop': // 佣金
                            $item['order_number'] = '';
                            break;
                        case 'order': // 订单
                            $item['order_number'] = $table_data['ordernumber'];
                            break;
                        case 'order_purchase': // 商家采购订单
                            $item['order_number']          = $table_data['order_number'];
                            $item['original_order_number'] = (string) Db::name('order')
                                ->where('id', $table_data['order_id'])
                                ->value('ordernumber');
                            break;
                        case 'order_settle': // 订单结算
                            $item['order_number']          = $table_data['order_number'];
                            $item['original_order_number'] = (string) Db::name('order')
                                ->where('id', $table_data['order_id'])
                                ->value('ordernumber');
                            break;
                        case 'shop_recharge': // 充值
                            $item['order_number'] = $table_data['order_number'];
                            break;
                        case 'shop_txmx': // 提现
                            $item['order_number'] = $table_data['tx_number'];
                            break;
                        case 'order_after_sale': // 退货
                            $item['order_number']          = $table_data['as_order_no'];
                            $item['original_order_number'] = (string) Db::name('order')
                                ->where('id', $table_data['order_id'])
                                ->value('ordernumber');
                            break;
                        default:
                            $item['order_number'] = '';
                    }
                }
                if ($item['source'] != ''){
                    $column = ShopWalletService::getWalletLogOrderNoColumnName($item['table']);
                    if ($column != ''){
                        $order_no = Db::name($item['table'])->where('id', $item['table_id'])->value($column);
                    }else{
                        $order_no = '';
                    }
                    $item['source'] = lang($item['source']);
                    $item['order_number'] = $order_no;
                }

                return $item;
            });

        $shop_wallet = Db::name('shop_wallet')->where('shop_id', $shop_id)->find();
        $month_start = strtotime(date('Y-m-01 00:00:00'));//本月开始时间戳
        $month_end   = strtotime(date('Y-m-t 23:59:59')); //本月结束时间戳
        //本月收入
        $month_income = Db::name('shop_detail')
            ->where(['shop_id' => $shop_id, 'de_type' => 1])
            ->whereBetween('time', [$month_start, $month_end])
            ->sum('price');
        //本月支出
        $month_pay = Db::name('shop_detail')
            ->where(['shop_id' => $shop_id, 'de_type' => 2])
            ->whereBetween('time', [$month_start, $month_end])
            ->sum('price');

        $this->assign([
            'filter'       => $filter,
            'list'         => $list,
            'page'         => $list->render(),
            'pnum'         => input('page/d'),
            'shop_wallet'  => $shop_wallet,
            'month_income' => $month_income,
            'month_pay'    => $month_pay,
            'shop_id'      => $shop_id,
        ]);

        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }

    public function info(){
        if(input('de_id')){
            $shop_id = session('shopsh_id');
            $de_id = input('de_id');

            $details = Db::name('shop_detail')->where('id',$de_id)->where('shop_id',$shop_id)->find();
            if($details){
                if($details['table']&&$details['table_id']){
                    $table_data = Db::name($details['table'])->where('id',$details['table_id'])->find();
                    if($table_data['order_number']){
                        $details['order_number'] = $table_data['order_number'];
                    }
                    if($table_data['ordernumber']){
                        $details['order_number'] = $table_data['ordernumber'];
                    }
                    if($table_data['tx_number']){
                        $details['order_number'] = $table_data['tx_number'];
                    }
                    if($table_data['th_number']){
                        $details['order_number'] = $table_data['th_number'];
                    }
                    if($details['sr_type']==1){
                        $details['order'] = Db::name('order_settle')->where('id',$details['table_id'])->find();
                    }
                }
                $this->assign('details',$details);
                return $this->fetch();
            }else{
                $this->error('明细信息错误');
            }
        }else{
            $this->error('明细信息错误');
        }
    }

    /**
     * @deprecated 废弃 使用 lst 方法
     * @return mixed
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function search(){
        $shop_id = session('shopsh_id');
        $where = array();
        $wallet = Db::name('shop_wallet')->where('shop_id',$shop_id)->find();
        $totalprice = $wallet['price'];

        $where['shop_id'] = $shop_id;

        if(input('post.de_zt') != ''){
            cookie("shopde_zt", input('post.de_zt'), 7200);
        }

        if(input('post.starttime') != ''){
            $shopdestarttime = strtotime(input('post.starttime'));
            cookie('shopdestarttime',$shopdestarttime,3600);
        }

        if(input('post.endtime') != ''){
            $shopdeendtime = strtotime(input('post.endtime'));
            cookie('shopdeendtime',$shopdeendtime,3600);
        }

        if(cookie('shopde_zt') != ''){
            $de_zt = (int)cookie('shopde_zt');
            if($de_zt != 0){
                switch($de_zt){
                    //收入
                    case 1:
                        $where['de_type'] = 1;
                        break;
                        //支出
                    case 2:
                        $where['de_type'] = 2;
                        break;
                }
            }
        }


        if(cookie('shopdeendtime') && cookie('shopdestarttime')){
            $where['time'] = array(array('egt',cookie('shopdestarttime')), array('lt',cookie('shopdeendtime')));
        }

        if(cookie('shopdestarttime') && !cookie('shopdeendtime')){
            $where['time'] = array('egt',cookie('shopdestarttime'));
        }

        if(cookie('shopdeendtime') && !cookie('shopdestarttime')){
            $where['time'] = array('lt',cookie('shopdeendtime'));
        }

        $list = Db::name('shop_detail')->where($where)->order('time desc')->paginate(50);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $search = 1;

        if(cookie('shopdestarttime')){
            $this->assign('starttime',cookie('shopdestarttime'));
        }

        if(cookie('shopdeendtime')){
            $this->assign('endtime',cookie('shopdeendtime'));
        }

        if(cookie('shopde_zt') != ''){
            $this->assign('de_zt',cookie('shopde_zt'));
        }

        if(input('post.filter')){
            $filter = input('post.filter');
        }else{
            $filter = 3;
        }

        $this->assign('search',$search);
        $this->assign('pnum', $pnum);
        $this->assign('filter',$filter);
        $this->assign('totalprice',$totalprice);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }


}
