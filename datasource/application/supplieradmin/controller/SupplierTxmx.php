<?php
namespace app\supplieradmin\controller;
use think\Db;

class SupplierTxmx extends Common{
    
    public function lst(){
        $suppler_id = session('suppliersh_id');
        $list = Db::name('supplier_txmx')->where('supplier_id',$suppler_id)->order('time desc')->paginate(25);
        $page = $list->render();
    
        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
    
        $this->assign(array(
            'list'=>$list,
            'page'=>$page,
            'pnum'=>$pnum
        ));
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }
    
    
    public function info(){
        if(input('tx_id')){
            $suppler_id = session('suppliersh_id');
            $tx_id = input('tx_id');
            $txs = Db::name('supplier_txmx')->where('id',$tx_id)->where('supplier_id',$suppler_id)->find();
            if($txs){
                $wallets = Db::name('supplier_wallet')->where('supplier_id',$suppler_id)->find();
                $txs['wallet_price'] = $wallets['price'];
                if(input('s')){
                    $this->assign('search',input('s'));
                }
                $this->assign('txs',$txs);
                return $this->fetch();
            }else{
                $this->error('参数错误');
            }
        }else{
            $this->error('缺少参数');
        }
    }
    
    public function search(){
        $suppler_id = session('suppliersh_id');
        
        if(input('post.keyword') != ''){
            cookie('shoptx_keyword',input('post.keyword'),7200);
        }else{
            cookie('shoptx_keyword',null);
        }
    
        if(input('post.tx_zt') != ''){
            cookie("shoptx_zt", input('post.tx_zt'), 7200);
        }
    
        if(input('post.starttime') != ''){
            $shoptxstarttime = strtotime(input('post.starttime'));
            cookie('shoptxstarttime',$shoptxstarttime,3600);
        }
    
        if(input('post.endtime') != ''){
            $shoptxendtime = strtotime(input('post.endtime'));
            cookie('shoptxendtime',$shoptxendtime,3600);
        }
    
        $where = array();
        
        $where['supplier_id'] = $suppler_id;
        
        if(cookie('shoptx_zt') != ''){
            $shoptx_zt = (int)cookie('shoptx_zt');
            if($shoptx_zt != 0){
                switch($shoptx_zt){
                    //待审核
                    case 1:
                        $where['checked'] = 0;
                        $where['complete'] = 0;
                        break;
                        //待打款
                    case 2:
                        $where['checked'] = 1;
                        $where['complete'] = 0;
                        break;
                        //已完成
                    case 3:
                        $where['checked'] = 1;
                        $where['complete'] = 1;
                        break;
                        //打款失败
                    case 4:
                        $where['checked'] = 1;
                        $where['complete'] = 2;
                        break;
                        //审核未通过
                    case 5:
                        $where['checked'] = 2;
                        $where['complete'] = 0;
                        break;
                }
            }
        }
    
        if(cookie('shoptx_keyword')){
            $where['tx_number'] = cookie('shoptx_keyword');
        }
    
        if(cookie('shoptxendtime') && cookie('shoptxstarttime')){
            $where['time'] = array(array('egt',cookie('shoptxstarttime')), array('lt',cookie('shoptxendtime')));
        }
    
        if(cookie('shoptxstarttime') && !cookie('shoptxendtime')){
            $where['time'] = array('egt',cookie('shoptxstarttime'));
        }
    
        if(cookie('shoptxendtime') && !cookie('shoptxstarttime')){
            $where['time'] = array('lt',cookie('shoptxendtime'));
        }
    
        $list =  Db::name('supplier_txmx')->where($where)->order('time desc')->paginate(50);
        $page = $list->render();
    
        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $search = 1;
    
        if(cookie('shoptxstarttime') != ''){
            $this->assign('starttime',cookie('shoptxstarttime'));
        }
    
        if(cookie('shoptxendtime') != ''){
            $this->assign('endtime',cookie('shoptxendtime'));
        }
    
        if(cookie('shoptx_keyword') != ''){
            $this->assign('keyword',cookie('shoptx_keyword'));
        }
    
        if(cookie('shoptx_zt') != ''){
            $this->assign('tx_zt',cookie('shoptx_zt'));
        }
    
        $this->assign('search',$search);
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }
    
    
    public function index(){
        $suppler_id = session('suppliersh_id');
        $wallets = Db::name('supplier_wallet')->where('supplier_id',$suppler_id)->field('price')->find();
        $cards = Db::name('supplier_bankcard')->where('supplier_id',$suppler_id)->field('*')->find();
        if($wallets && $cards){
            $this->assign('price',$wallets['price']);
            $this->assign('cards',$cards);
            $this->assign('txje',get_config_value('shopmintixian'));
            return $this->fetch();
        }elseif(!$wallets){
            $this->error('参数错误');
        }elseif(!$cards){
            $this->redirect('supplier_bankcard/info');
        }
    }
    
    public function tixian(){
        if(request()->isPost()){
            $admin_id = session('supplieradmin_id');
            $suppler_id = session('suppliersh_id');
            $paypwd = Db::name('supplier_admin')->where('id',$admin_id)->value('paypwd');
            if(!$paypwd){
                datamsg(5,'请先设置支付密码');
            }

            if(!input('post.price')){
                datamsg(0,'请填写提现金额');
            }

            if(!input('post.pay_type')){
                datamsg(0,'请选择提现方式');
            }

            $payType = input('post.pay_type');
            $cards = Db::name('supplier_bankcard')->where('supplier_id',$suppler_id)->find();
            switch ($payType){
                case '1':
                    if(empty($cards['name']) || empty($cards['card_number']) || empty($cards['bank_name']) ){
                        datamsg(0,'请先完善银行卡信息');
                    }
                    break;
                case '2':
                    if(empty($cards['usdt_trc20'])){
                        datamsg(0,'请先完善USDT TRC20信息');
                    }
                    break;
                case '3':
                    if(empty($cards['usdt_erc20'])){
                        datamsg(0,'请先完善USDT ERC20信息');
                    }
                    break;
                case '4':
                    if(empty($cards['eth'])){
                        datamsg(0,'请先完善ETH信息');
                    }
                    break;
                default:
                    datamsg(0,'收款方式参数错误');
            }


            $pay_password = input('post.pay_password');
            if($paypwd != md5($pay_password)){
                datamsg(0,'支付密码错误');
            }

            if(!preg_match("/(^[1-9]([0-9]+)?(\\.[0-9]{1,2})?$)|(^(0){1}$)|(^[0-9]\\.[0-9]([0-9])?$)/", input('post.price'))){
                datamsg(0,'提现金额格式错误');
            }
            $price = input('post.price');
            $webconfig = $this->webconfig;
            if($price < $webconfig['shopmintixian']){
                datamsg(0,'每次最少提现'.$webconfig['shopmintixian'].'元');
            }


            $wallets = Db::name('supplier_wallet')->where('supplier_id',$suppler_id)->find();

            if(!$wallets || $wallets['price'] < $price){
                datamsg(0,'您的钱包余额不足，提现失败');
            }

            $txmxnum = Db::name('supplier_txmx')->where('supplier_id',$suppler_id)->where('checked','<>',2)->where('complete','<>',2)->whereTime('time', 'month')->count();
            if($txmxnum > $webconfig['shoptixiancishu']){
                datamsg(0,'每月最多提现'.$webconfig['shoptixiancishu'].'次');
            }
            $tx_number = 'SHTX'.date('YmdHis').substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
            $txmxs = Db::name('supplier_txmx')->where('tx_number',$tx_number)->find();
            if(!$txmxs){
                $shengshiqu = $cards['province'].$cards['city'].$cards['area'];
                // 启动事务
                Db::startTrans();
                try{
                    $txId = Db::name('supplier_txmx')->insertGetId(array(
                        'tx_number'=>$tx_number,
                        'price'=>$price,
                        'time'=>time(),
                        'supplier_id'=>$suppler_id,
                        'card_number'=>$cards['card_number'],
                        'zs_name'=>$cards['name'],
                        'bank_name'=>$cards['bank_name'],
                        'shengshiqu'=> '',
                        'branch_name'=>$cards['branch_name'],
                        'pay_type'=> $payType,
                        'usdt_trc20' =>$cards['usdt_trc20'],
                        'usdt_erc20' =>$cards['usdt_erc20'],
                        'eth' =>$cards['eth'],
                    ));

                    Db::name('supplier_wallet')->where('id',$wallets['id'])->setDec('price', $price);
                    Db::name('supplier_detail')->insert(array('de_type'=>2,'zc_type'=>1,'price'=>$price,'tx_id'=>$txId,'supplier_id'=>$suppler_id,'wat_id'=>$wallets['id'],'time'=>time()));
                    // 提交事务
                    Db::commit();
                    $value = array('status'=>1,'mess'=>'提现申请成功，平台将尽快处理');
                } catch (\Exception $e) {
                    // 回滚事务
                    
                    Db::rollback();
                    $value = array('status'=>0,'mess'=>'申请提现失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'申请提现失败，请重试');
            }


            return json($value);
        }
    }
}
