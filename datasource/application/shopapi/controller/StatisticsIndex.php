<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;
use think\Loader;
use think\Validate;
use app\shop\model\Customer as CustomerMx;

class StatisticsIndex extends Common{
    /**
     * 柱状统计图
     * 今年每个月的销售情况
     */
    public function chartsDataColumn1(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_id = $tokenRes['shop_id'];
            $admin_id = $tokenRes['shop_admin_id'];
        }
        $monthSalenum = [];
        $monthTuinum = [];
        $monthHuannum = [];
        $monthText = [];
        $thisYear = strtotime(date('Y',time())."-01-01 00:00:00");
        // 全年各月销售量、退款量、换货量
        for ($i=1; $i <= 12; $i++) {
            $monthSalenum[] = Db::name('order')->alias('a')->where('a.shop_id',$shop_id)->where("FROM_UNIXTIME(a.addtime,'%m') = ".$i)->where("a.addtime",">=",$thisYear)->count();
            $monthTuinum[] = Db::name('order_goods')->alias('a')->join('sp_order b','a.order_id = b.id','INNER')->where('a.shop_id',$shop_id)->where('a.th_status','in','1,2,3,4,9')->where('b.state',1)->where("FROM_UNIXTIME(b.addtime,'%m') = ".$i)->where("b.addtime",">=",$thisYear)->count();
            $monthHuannum[] = Db::name('order_goods')->alias('a')->join('sp_order b','a.order_id = b.id','INNER')->where('b.shop_id',$shop_id)->where('a.th_status','in','5,6,7,8')->where('b.state',1)->where("FROM_UNIXTIME(b.addtime,'%m') = ".$i)->where("b.addtime",">=",$thisYear)->count();
            $monthText[] = "{$i}月";
        }
        $responseResult['categories'] = $monthText;
        $responseResult['series'][] = ['name'=>"月销量","data"=>$monthSalenum];
        $responseResult['series'][] = ['name'=>"退款量","data"=>$monthTuinum];
        $responseResult['series'][] = ['name'=>"换货量","data"=>$monthHuannum];
        datamsg(200,'获取成功',set_lang($responseResult));
    }


    /**
     * 饼形图
     * 本月销量统计
     */
    public function chartsDataPie1(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_id = $tokenRes['shop_id'];
            $admin_id = $tokenRes['shop_admin_id'];
        }
        $year = date('Y',time());
        $year2 = $year+1;
        $month = date('m',time());
        $nowmonth = strtotime($year.'-'.$month.'-01 00:00:00');
        $lastyear = strtotime($year2.'-01-01 00:00:00');
        $month_salenum = Db::name('order_goods')->alias('a')->join('sp_order b','a.order_id=b.id','INNER')->where('b.shop_id',$shop_id)->where('b.state',1)->where('b.addtime','egt',$nowmonth)->where('b.addtime','lt',$lastyear)->count();
        $month_tuinum = Db::name('order_goods')->alias('a')->join('sp_order b','a.order_id = b.id','INNER')->where('b.shop_id',$shop_id)->where('a.th_status','in','1,2,3,4,9')->where('b.state',1)->where('b.addtime','egt',$nowmonth)->where('b.addtime','lt',$lastyear)->count();
        $month_huannum = Db::name('order_goods')->alias('a')->join('sp_order b','a.order_id = b.id','INNER')->where('b.shop_id',$shop_id)->where('a.th_status','in','5,6,7,8')->where('b.state',1)->where('b.addtime','egt',$nowmonth)->where('b.addtime','lt',$lastyear)->count();
        $responseResult['series'][] = [
            'data'=>[
                ['name'=>'销售量',"value"=>$month_salenum],
                ['name'=>'退款量',"value"=>$month_tuinum],
                ['name'=>'换货量',"value"=>$month_huannum]
            ]
        ];
        datamsg(200,'获取成功',set_lang($responseResult));
    }



    /**
     * 饼形图
     * 订单份额统计
     */
    public function chartsDataPie2(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_id = $tokenRes['shop_id'];
            $admin_id = $tokenRes['shop_admin_id'];
        }
        // 本月所有订单
        $month_order_num_all = Db::name('order')->where('shop_id',$shop_id)->whereTime('addtime','m')->count();
        // 本月已成交订单
        $deal_num = Db::name('order')->where('shop_id',$shop_id)->whereTime('addtime','m')->where('order_status',1)->count();
        // 本月待支付订单
        $dai_num = Db::name('order')->where('shop_id',$shop_id)->whereTime('addtime','m')->where('state',0)->count();
        // 本月售后订单
        $shou_num = Db::name('order')->where('shop_id',$shop_id)->whereTime('addtime','m')->where('shouhou',1)->count();

        if($month_order_num_all > 0){
            $deal_lv = sprintf("%.2f",$deal_num/$month_order_num_all)*100;
            $dai_lv = sprintf("%.2f",$dai_num/$month_order_num_all)*100;
            $shou_lv = sprintf("%.2f",$shou_num/$month_order_num_all)*100;
        }else{
            $deal_lv = 0;
            $dai_lv = 0;
            $shou_lv = 0;
        }
        $responseResult['series'][] = [
            'data'=>[
                ['name'=>'售后率',"value"=>$shou_lv],
                ['name'=>'成交率',"value"=>$deal_lv],
                ['name'=>'待支付率',"value"=>$dai_lv]
            ]
        ];
        datamsg(200,'获取成功',set_lang($responseResult));
    }
}