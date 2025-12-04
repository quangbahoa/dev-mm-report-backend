<?php
namespace app\admin\controller;
use app\admin\controller\Common;
use app\Service\OrderService;
use think\Db;

class ShopThapply extends Common{

    public function lst(){
        $shop_id = session('shop_id');

        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3,4,5,6,7,10))){
            $filter = 10;
        }
        if ($filter != 10){
            $where = array('a.apply_status'=>$filter - 1);
        }

        $list = Db::name('th_apply')->alias('a')
            ->join('sp_member b','a.user_id = b.id','LEFT')
            ->join('sp_shops c','a.shop_id = c.id','LEFT')
            ->field('a.id,a.th_number,a.refund_price,a.apply_status,a.apply_time,a.status,b.user_name,b.phone,c.shop_name')
            ->where($where)
            ->order('a.apply_time desc')
            ->paginate(25);
        $page = $list->appends(request()->param())->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $this->assign('filter',$filter);
        $this->assign('pnum',$pnum);
        $this->assign('page',$page);// 赋值分页输出
        $this->assign('list',$list);// 赋值数据集
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //退换申请详情
    public function info(){
        if(input('th_id')){
            $shop_id = session('shop_id');
            $th_id = input('th_id');
            $applys = Db::name('th_apply')->alias('a')
                ->field('a.*,b.user_name,b.phone,c.shop_name,c.contacts,c.telephone,c.shengshiqu,c.address')
                ->join('sp_member b','a.user_id = b.id','LEFT')
                ->join('sp_shops c','a.shop_id = c.id','LEFT')
                ->where('a.id',$th_id)
                ->where('a.shop_id','neq',$shop_id)
                ->find();
            if($applys){

                $order_goods = Db::name('order_goods')->where('id',$applys['orgoods_id'])->find();
                $OrderService = new OrderService();
                $order_goods = $OrderService->thumbUrlRow($order_goods);
                $thpicres = Db::name('thapply_pic')->where('th_id',$th_id)->select();
                $psres = Db::name('logistics')->where('is_show',1)->field('id,log_name')->order('sort asc')->select();

                $orders = Db::name('order')->alias('a')
                    ->field('a.*,b.user_name,b.phone')
                    ->join('sp_member b','a.user_id = b.id','LEFT')
                    ->where('a.id',$applys['order_id'])
                    ->where('a.shop_id','neq',$shop_id)
                    ->find();
                if($orders['state'] == 1 && $orders['fh_status'] == 0 && $orders['order_status'] == 0){
                    $orders['zhuangtai'] = 1;
                }elseif($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 0){
                    $orders['zhuangtai'] = 2;
                }elseif($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 1){
                    $orders['zhuangtai'] = 3;
                }elseif($orders['state'] == 0 && $orders['fh_status'] == 0 && $orders['order_status'] == 0){
                    $orders['zhuangtai'] = 4;
                }elseif($orders['order_status'] == 2){
                    $orders['zhuangtai'] = 5;
                }

                $this->assign('applys',$applys);
//                $this->assign('tuiwulius',$tuiwulius);
                $this->assign('order_goods',$order_goods);
                $this->assign('thpicres',$thpicres);
//                $this->assign('wulius',$wulius);
                $this->assign('psres',$psres);
                $this->assign('orders',$orders);
                return $this->fetch();
            }else{
                $this->error('订单信息错误');
            }
        }else{
            $this->error('缺少订单信息');
        }
    }

    public function search(){
        $shop_id = session('shop_id');

        if(input('keyword') != ''){
            cookie('shth_keyword',input('keyword'),7200);
        }else{
            cookie('shth_keyword',null);
        }

        if(input('shop_name') != ''){
            cookie('shth_shop_name',input('shop_name'),7200);
        }else{
            cookie('shth_shop_name',null);
        }

        if(input('thfw_id') != ''){
            cookie("shthfw_id", input('thfw_id'), 7200);
        }

        if(input('th_status') != ''){
            cookie("shth_status", input('th_status'), 7200);
        }

        if(input('starttime') != ''){
            $shthstarttime = strtotime(input('starttime'));
            cookie('shthstarttime',$shthstarttime,7200);
        }

        if(input('endtime') != ''){
            $shthendtime = strtotime(input('endtime'));
            cookie('shthendtime',$shthendtime,7200);
        }

        $where = array();
        $where['a.shop_id'] = array('neq',$shop_id);

        if(cookie('shthfw_id') != ''){
            $shthfw_id = (int)cookie('shthfw_id');
            if($shthfw_id != 0){
                switch($shthfw_id){
                    //仅退款
                    case 1:
                        $where['a.status'] = 1;
                        break;
                        //退货退款
                    case 2:
                        $where['a.status'] = 2;
                        break;
                        //换货
                    case 3:
                        $where['a.status'] = 3;
                        break;
                }
            }
        }

        if(cookie('shth_status') != ''){
            $shth_status = cookie('shth_status');
            if($shth_status != 0){
                switch($shth_status){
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

        if(cookie('shthendtime') && cookie('shthstarttime')){
            $where['a.apply_time'] = array(array('egt',cookie('shthstarttime')), array('lt',cookie('shthendtime')));
        }

        if(cookie('shthstarttime') && !cookie('shthendtime')){
            $where['a.apply_time'] = array('egt',cookie('shthstarttime'));
        }

        if(cookie('shthendtime') && !cookie('shthstarttime')){
            $where['a.apply_time'] = array('lt',cookie('shthendtime'));
        }

        if(cookie('shth_keyword')){
            $keyword = cookie('shth_keyword');
            $where['a.th_number'] = ['like', "%{$keyword}%"];
        }

        if(cookie('shth_shop_name')){
            $shops = Db::name('shops')->where('shop_name',cookie('shth_shop_name'))->where('id','neq',$shop_id)->field('id')->find();
            if($shops){
                $where['a.shop_id'] = $shops['id'];
            }else{
                $where['a.shop_id'] = 'aa';
            }
        }

        $list = Db::name('th_apply')->alias('a')
            ->field('a.id,a.th_number,a.apply_status,a.apply_time,b.user_name,b.phone,c.shop_name,d.cate_name,a.status')
            ->join('sp_member b','a.user_id = b.id','LEFT')
            ->join('sp_shops c','a.shop_id = c.id','LEFT')
            ->join('sp_thcate d','a.status = d.id','LEFT')
            ->where($where)
            ->order('a.apply_time desc')
            ->paginate(25);
        $page = $list->appends(request()->param())->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $search = 1;

        if(cookie('shthstarttime')){
            $this->assign('starttime',cookie('shthstarttime'));
        }

        if(cookie('shthendtime')){
            $this->assign('endtime',cookie('shthendtime'));
        }

        if(cookie('shth_keyword')){
            $this->assign('keyword',cookie('shth_keyword'));
        }

        if(cookie('shth_status') != ''){
            $this->assign('th_status',cookie('shth_status'));
        }

        if(cookie('shthfw_id') != ''){
            $this->assign('thfw_id',cookie('shthfw_id'));
        }

        $this->assign('search',$search);
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('filter',10);
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }


}

