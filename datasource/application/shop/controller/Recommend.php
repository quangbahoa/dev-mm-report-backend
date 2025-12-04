<?php

namespace app\shop\controller;

use think\Db;

class Recommend extends Common{

    //推荐商家列表
    public function lst()
    {
        $shop_id = session('shopsh_id');

        $month_start = strtotime(date('Y-m-01', strtotime('-1 month')));        //上月开始时间戳
        $month_end   = strtotime(date('Y-m-t 23:59:59', strtotime('-1 month')));//上月结束时间戳

        $keyword    = input('keyword/s', '', fn($val) => trim($val));
        $start_time = input('starttime/s', '');
        $end_time   = input('endtime/s', '');

        $where = [];

        if ($keyword !== '') {
            $where['b.shop_name'] = ['like', "%{$keyword}%"];
        }
        if ($start_time !== '') {
            $where['a.add_time'][] = ['>=', strtotime($start_time.' 00:00:00')];
        }

        if ($end_time !== '') {
            $where['a.add_time'][] = ['<=', strtotime($end_time.' 23:59:59')];
        }

        $list = Db::name('shop_recommend')->alias('a')
            ->join('shops b', 'a.shop_id = b.id')
            ->field('a.id,a.shop_id,a.add_time,b.shop_name')
            ->where('a.pid', $shop_id)
            ->where($where)
            ->order('a.add_time', 'asc')
            ->paginate(25, false, ['query' => request()->param()])
            ->each(function ($v) use ($month_start, $month_end) {
                //店铺上月销售额
                $v['month_sale'] = Db::name('order')
                    ->where(['shop_id' => $v['shop_id'], 'state' => 1, 'shouhou' => 0])
                    ->whereBetween('pay_time', [$month_start, $month_end])
                    ->sum('total_price');

                //店铺上月佣金
                $v['month_commission'] = Db::name('commission_shop_log')
                    ->where(['shop_id' => $v['shop_id']])
                    ->whereBetween('addtime', [$month_start, $month_end])
                    ->sum('price');

                return $v;
            });

        //商家佣金规则说明
        $explain = get_config_value('shop_commission_explain');

        //商家本月订单处理率
        $number = $this->getMonthOrderDealRate(strtotime(date('Y-m-01')), strtotime(date('Y-m-t 23:59:59')), $shop_id);

        // 获取上个月的第一天
        $firstDayOfLastMonth = date('Y-m-01', strtotime('last month'));
        // 获取上个月最后一天
        $lastDayOfLastMonth = date('Y-m-t', strtotime('last month'));
        $number_last        = $this->getMonthOrderDealRate(strtotime($firstDayOfLastMonth),
            strtotime($lastDayOfLastMonth), $shop_id);

        $recode = Db::name('shops')->where(['id' => $shop_id])->value('recode');

        $this->assign([
            'list'        => $list,
            'page'        => $list->render(),
            'pnum'        => input('page/d', 1),
            'explain'     => $explain,
            'number'      => $number,
            'number_last' => $number_last,
            'recode'      => $recode,
        ]);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }

    public function getMonthOrderDealRate($start_time,$end_time,$shop_id){
        $orders = Db::name('order')->field('fh_status,fh_time,send_out,is_fine')
            ->where(['shop_id'=>$shop_id,'state'=>1])
            ->whereBetween('addtime',[$start_time,$end_time])
            ->select();
        $num = 0;
        foreach ($orders as $vv){
            if ($vv['fh_status'] == 0 && $vv['send_out'] < time()){
                $num++;
            }
            if ($vv['fh_status'] == 1 && $vv['is_send_out'] == 1){
                $num++;
            }
        }
        return count($orders)>0?sprintf('%.2f',((count($orders)-$num)/(count($orders)))*100):0;
    }

    //联盟佣金列表
    public function commission(){
        $shop_id = session('shopsh_id');

        $start = input('start/s', '');
        $end   = input('endtime/s', '');

        $where = [];

        if ($start !== '') {
            $where['a.date'][] = ['>=', date('Ym', strtotime($start.' 00:00:00'))];
        }

        if ($end !== '') {
            $where['a.date'][] = ['<=', date('Ym', strtotime($end.' 23:59:59'))];
        }

        $list = Db::name('commission_shop')->alias('a')
            ->join('shops c', 'a.from_shop_id = c.id', 'LEFT')
            ->field('a.shop_id,a.date,c.shop_name,sum(a.total_price) as total_price,sum(total_order_amount) as total_order_amount,a.order_deal_rate,a.profit_rate')
            ->where('a.shop_id', $shop_id)
            ->where($where)
            ->order('a.date', 'desc')
            ->group('a.date')
            ->paginate(25, false, ['query' => request()->param()]);

        $this->assign([
            'list'  => $list,
            'page'  => $list->render(),
            'pnum'  => input('page/d', 1),
            'start' => $start,
            'end'   => $end,
        ]);
        if(request()->isAjax()){
            return $this->fetch('recommend/commission/ajaxpage');
        }
        return $this->fetch('recommend/commission/lst');
    }

    public function commission_log(){
        $shop_id = session('shopsh_id');
        $from_shop_id = input('from_shop_id');
        $where = [];
        if($from_shop_id){
            $where['a.from_shop_id'] = $from_shop_id;
        }
        $date = input('date');
        if($date){
            $where['a.date'] = $date;
        }
        $keyword = '';
        if (input('keyword')){
            $keyword = input('keyword');
            $where['c.shop_name'] = ['like','%'. $keyword .'%'];
        }

        $start = '';
        if (input('post.start')){
            $start = strtotime(input('post.start').' 00:00:00');
            $where['a.add_time'] = ['>',$start];
        }

        $end = '';
        if (input('post.end')){
            $end = strtotime(input('post.end').' 23:59:59');
            if ($start){
                $where['a.addtime'] = ['between',[$start,$end]];
            }else{
                $where['a.addtime'] = ['<',$end];
            }
        }

        $list = Db::name('commission_shop_log')->alias('a')
            ->join('order b','a.order_id = b.id','LEFT')
            ->join('shops c','a.from_shop_id = c.id','LEFT')
            ->field('a.*,c.shop_name,b.ordernumber')
            ->where('a.shop_id',$shop_id)
            ->where($where)
            ->order('a.addtime','desc')
            ->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $this->assign(array(
            'list'=>$list,
            'page'=>$page,
            'pnum'=>$pnum,
            'keyword'=>$keyword,
            'start'=>$start,
            'end'=>$end,
        ));
        if(request()->isAjax()){
            return $this->fetch('recommend/commission_log/ajaxpage');
        }else{
            return $this->fetch('recommend/commission_log/lst');
        }
    }

    public function commission_shop(){
        $shop_id = session('shopsh_id');
        $where = [];
        $from_shop_id = input('from_shop_id');
        if($from_shop_id){
            $where['a.from_shop_id'] = $from_shop_id;
        }
        $date = input('date');
        if($date){
            $where['a.date'] = $date;
        }
        $keyword = '';
        if (input('keyword')){
            $keyword = input('keyword');
            $where['c.shop_name'] = ['like','%'. $keyword .'%'];
        }

        $start = '';
        if (input('post.start')){
            $start = strtotime(input('post.start').' 00:00:00');
            $where['a.add_time'] = ['>',$start];
        }

        $end = '';
        if (input('post.end')){
            $end = strtotime(input('post.end').' 23:59:59');
            if ($start){
                $where['a.add_time'] = ['between',[$start,$end]];
            }else{
                $where['a.add_time'] = ['<',$end];
            }
        }

        $list = Db::name('commission_shop')->alias('a')
            ->join('shops c','a.from_shop_id = c.id','LEFT')
            ->field('a.*,c.shop_name')
            ->where('a.shop_id',$shop_id)
            ->where($where)
            ->order('a.addtime','desc')
            ->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $this->assign(array(
            'list'=>$list,
            'page'=>$page,
            'pnum'=>$pnum,
            'keyword'=>$keyword,
            'start'=>$start,
            'end'=>$end,
        ));
        if(request()->isAjax()){
            return $this->fetch('recommend/commission_shop/ajaxpage');
        }else{
            return $this->fetch('recommend/commission_shop/lst');
        }
    }
}
