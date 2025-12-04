<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use think\Db;

class SupplierTxmx extends Common{
    
    public function getShopTxmxList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }
        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;

        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3))){
            $filter = 3;
        }
        $list = Db::name('shop_txmx')->where('shop_id',$supplierId)->order('time desc')->limit($offset,$perpage)->select();

        datamsg(200, '获取商家提现列表成功',$list);
    }
    
    
    public function getByIdTxmxInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $data = input('post.');
        if(!$data['id']){
            datamsg(400, '缺少参数');
        }
        $txs = Db::name('shop_txmx')->where('id',$data['id'])->where('shop_id',$supplierId)->find();
        if(!$txs){
            datamsg(400, '参数错误');
        }
        $wallets = Db::name('shop_wallet')->where('shop_id',$supplierId)->find();
        $txs['wallet_price'] = $wallets['price'];
        datamsg(200, '获取提现详情信息成功',$txs);
    }
    
    public function search(){
        $supplierId = session('shopsh_id');
        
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
        
        $where['shop_id'] = $supplierId;
        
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
    
        $list =  Db::name('shop_txmx')->where($where)->order('time desc')->paginate(50);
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
    
    //获取账户信息
    public function getSupplierWalletIndex(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
        }

        $wallets = Db::name('supplier_wallet')->where('supplier_id',$supplierId)->field('price')->find();
        $data = [];
        $data['wallets']    =   $wallets;
        $data['txje']       =   get_config_value('shopmintixian');
        datamsg(200, '获取账户明细成功',$data);
    }
    //申请提现
    public function applySupplierTixian()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }

        $data = input('post.');
        $paypwd = Db::name('supplier_admin')->where('id',$supplierAdminId)->value('paypwd');
        if(!$paypwd){
            datamsg(400,'请先设置支付密码');
        }

        if(!$data['price']){
            datamsg(400,'请填写提现金额');
        }

        if(!$data['pay_type']){
            datamsg(400,'请选择提现方式');
        }

        $cards = Db::name('supplier_bankcard')->where('supplier_id',$supplierId)->find();
        switch ($data['pay_type']){
            case '1':
                if(empty($cards['name']) || empty($cards['card_number']) || empty($cards['bank_name']) ){
                    datamsg(400,'请先完善银行卡信息');
                }
                break;
            case '2':
                if(empty($cards['usdt_trc20'])){
                    datamsg(400,'请先完善USDT TRC20信息');
                }
                break;
            case '3':
                if(empty($cards['usdt_erc20'])){
                    datamsg(400,'请先完善USDT ERC20信息');
                }
                break;
            case '4':
                if(empty($cards['eth'])){
                    datamsg(400,'请先完善ETH信息');
                }
                break;
            default:
                datamsg(400,'收款方式参数错误');
        }


        if($paypwd != md5($data['pay_password'])){
            datamsg(400,'支付密码错误');
        }

        if(!preg_match("/(^[1-9]([0-9]+)?(\\.[0-9]{1,2})?$)|(^(0){1}$)|(^[0-9]\\.[0-9]([0-9])?$)/", $data['price'])){
            datamsg(400,'提现金额格式错误');
        }

        $webconfig = $this->webconfig;
        if($data['price'] < $webconfig['shopmintixian']){
            datamsg(400,'每次最少提现'.$webconfig['shopmintixian'].'元');
        }


        $wallets = Db::name('shop_wallet')->where('shop_id',$supplierId)->find();

        if(!$wallets || $wallets['price'] < $data['price']){
            datamsg(400,'您的钱包余额不足，提现失败');
        }

        $txmxnum = Db::name('shop_txmx')->where('shop_id',$supplierId)->where('checked','<>',2)->where('complete','<>',2)->whereTime('time', 'month')->count();
        if($txmxnum > $webconfig['shoptixiancishu']){
            datamsg(400,'每月最多提现'.$webconfig['balance_withdraw_max_number'].'次');
        }
        $tx_number = 'SHTX'.date('YmdHis').substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
        $txmxs = Db::name('shop_txmx')->where('tx_number',$tx_number)->find();
        if(!$txmxs) {
            $shengshiqu = $cards['province'] . $cards['city'] . $cards['area'];
            // 启动事务
            Db::startTrans();
            try {
                $txId = Db::name('shop_txmx')->insertGetId(array(
                    'tx_number' => $tx_number,
                    'price' => $data['price'],
                    'time' => time(),
                    'shop_id' => $supplierId,
                    'card_number' => $cards['card_number'],
                    'zs_name' => $cards['name'],
                    'bank_name' => $cards['bank_name'],
                    'shengshiqu' => '',
                    'branch_name' => $cards['branch_name'],
                    'pay_type' => $data['pay_type'],
                    'usdt_trc20' => $cards['usdt_trc20'],
                    'usdt_erc20' => $cards['usdt_erc20'],
                    'eth' => $cards['eth'],
                ));

                Db::name('shop_wallet')->where('id', $wallets['id'])->setDec('price', $data['price']);
                Db::name('shop_detail')->insert(array('de_type' => 2, 'zc_type' => 1, 'price' => $data['price'], 'tx_id' => $txId, 'shop_id' => $supplierId, 'wat_id' => $wallets['id'], 'time' => time()));
                // 提交事务
                Db::commit();
                datamsg(200, '提现申请成功，平台将尽快处理');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(400, '申请提现失败');
            }
        }
    }
}
