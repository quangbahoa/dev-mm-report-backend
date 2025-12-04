<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use think\Db;

class SupplierDetail extends Common{
    //获取账户明细
    public function getSupplierDetailList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
        }

        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }

        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3))){
            $filter = 3;
        }

        $where = array();
        
        switch ($filter){
            case 1:
                //收入
                $where = array('supplier_id'=>$supplierId,'de_type'=>1);
                break;
            case 2:
                //支出
                $where = array('supplier_id'=>$supplierId,'de_type'=>2);
                break;
            case 3:
                //全部
                $where = array('supplier_id'=>$supplierId);
                break;
        }
        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;

        $list = Db::name('supplier_detail')->where($where)->order('time desc')->limit($offset,$perpage)
            ->select();
        foreach ($list as $k => $v){
            if($v['de_type'] == 1){
                //收入
                switch ($v['sr_type']){
                    //订单完成
                    case 1:
                        $list[$k]['ordernumber'] = Db::name('order')->where('id',$v['order_id'])->where('supplier_id',$supplierId)->value('ordernumber');
                        break;
                }
            }elseif($v['de_type'] == 2){
                //支出
                switch ($v['zc_type']){
                    //提现
                    case 1:
                        $list[$k]['tx_number'] = Db::name('shop_txmx')->where('id',$v['tx_id'])->where('supplier_id',$supplierId)->value('tx_number');
                        break;
                }
            }
        }

        $wallet = Db::name('supplier_wallet')->where('supplier_id',$supplierId)->find();
        $totalprice = $wallet['price'];
        $data = [];
        $data['list'] = $list;
        $data['filter'] = $filter;
        $data['totalprice'] = $totalprice;
        datamsg(200, '获取账户明细成功',$data);

    }
    //根据钱包记录id获取详情
    public function getShopDetailinfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }

        $de_id = input('de_id');

        $details = Db::name('shop_detail')->where('id',$de_id)->where('shop_id',$supplierId)->find();
        if(!$details){
            datamsg(400, '明细信息错误');
        }
        if($details['de_type'] == 1){
            //收入
            switch ($details['sr_type']){
                //订单完成
                case 1:
                    $details['ordernumber'] = Db::name('order')->where('id',$details['order_id'])->where('shop_id',$supplierId)->value('ordernumber');
                    if(!$details['ordernumber']){
                        datamsg(400, '获取钱包明细详情失败');
                    }
                    break;
            }
        }elseif($details['de_type'] == 2){
            //支出
            switch ($details['zc_type']){
                //提现
                case 1:
                    $details['tx_number'] = Db::name('shop_txmx')->where('id',$details['tx_id'])->where('shop_id',$supplierId)->value('tx_number');
                    if(!$details['tx_number']){
                        datamsg(400, '获取钱包明细详情失败');
                    }
                    break;
            }
        }

        datamsg(200, '获取钱包明细详情成功',$details);


    }
    
    public function search(){
        $supplierId = session('shopsh_id');
        $where = array();
        $wallet = Db::name('shop_wallet')->where('shop_id',$supplierId)->find();
        $totalprice = $wallet['price'];
        
        $where['shop_id'] = $supplierId;
        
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
