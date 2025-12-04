<?php
namespace app\admin\controller;
use app\admin\controller\Common;
use think\Db;

class RzOrder extends Common{

    public function lst(){
        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3))){
            $filter = 3;
        }

        $where = array();

        switch ($filter){
            case 1:
                //已支付
                $where = array('state'=>1);
                break;
            case 2:
                //未支付
                $where = array('state'=>0);
                break;
            case 3:
                //全部
                break;
        }

        $list = Db::name('rz_order')
            ->field('id,ordernumber,contacts,telephone,total_price,state,addtime,zf_type,type')
            ->where($where)
            ->order('addtime desc')
            ->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $prores = Db::name('province')->field('id,pro_name,zm')->order('sort asc')->select();

        $this->assign(array(
            'list'=>$list,
            'page'=>$page,
            'pnum'=>$pnum,
            'prores'=>$prores,
            'filter'=>$filter
        ));
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }

    }

    public function info(){
        if(input('order_id')){
            $id = input('order_id');
            $orders = Db::name('rz_order')->where('id',$id)->find();
            if($orders){
                //银行卡支付
                $orderCard = db('order_card')->where('order_number',$orders['ordernumber'])->find();
                if(input('s')){
                    $this->assign('search',input('s'));
                }
                $this->assign('order_card',$orderCard);
                $this->assign('orders',$orders);
                return $this->fetch();
            }else{
                $this->error('参数错误');
            }
        }else{
            $this->error('缺少参数');
        }
    }


    public function search(){
        if(input('post.keyword') != ''){
            cookie('rzorder_keyword',input('post.keyword'),7200);
        }else{
            cookie('rzorder_keyword',null);
        }

        if(input('post.search_type') != ''){
            cookie('rzorder_type',input('post.search_type'),7200);
        }

        if(input('post.zhifu_type') != ''){
            cookie("rzorder_zhifu_type", input('post.zhifu_type'), 7200);
        }

        $where = array();

        if(cookie('rzorder_zhifu_type') != ''){
            $rzorder_zhifu_type = (int)cookie('rzorder_zhifu_type');
            if($rzorder_zhifu_type != 0){
                switch($rzorder_zhifu_type){
                    //已支付
                    case 1:
                        $where['a.state'] = 1;
                        break;
                        //待支付
                    case 2:
                        $where['a.state'] = 0;
                        break;
                }
            }
        }

        if(cookie('rzorder_type')){
            if(cookie('rzorder_type') == 1 && cookie('rzorder_keyword')){
                $where['a.ordernumber'] = cookie('rzorder_keyword');
            }elseif(cookie('rzorder_type') == 2 && cookie('rzorder_keyword')){
                $where['a.telephone'] = cookie('rzorder_keyword');
            }
        }


        $list = Db::name('rz_order')->alias('a')
            ->field('a.id,a.ordernumber,a.contacts,a.telephone,a.total_price,a.state,a.addtime')
            ->where($where)
            ->order('addtime desc')
            ->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $search = 1;

        if(cookie('rzorder_keyword') != ''){
            $this->assign('keyword',cookie('rzorder_keyword'));
        }

        if(cookie('rzorder_type') != ''){
            $this->assign('search_type',cookie('rzorder_type'));
        }

        if(cookie('rzorder_zhifu_type') != ''){
            $this->assign('zhifu_type',cookie('rzorder_zhifu_type'));
        }

        $this->assign('search',$search);
        $this->assign('pnum', $pnum);
        $this->assign('filter',3);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }
}
