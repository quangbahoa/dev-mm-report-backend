<?php
namespace app\shop\controller;
use app\Service\Notification\NotificationService;
use app\shop\controller\Common;
use think\Db;

class ShopTxmx extends Common{

    public function lst()
    {
        $shop_id = session('shopsh_id');

        $keyword = input('keyword/s', '', fn($val) => trim($val));
        $start_time   = input('starttime/s', '');
        $end_time     = input('endtime/s', '');
        $tx_zt = input('tx_zt/d', 0, fn($val) => in_array($val, [1, 2, 3, 4, 5]) ? (int) $val : 0);

        $query = Db::name('shop_txmx')
            ->where('shop_id', $shop_id)
            ->order('time desc');

        if ($keyword !== '') {
            $query->where('tx_number', 'like', "%{$keyword}%");
        }

        if ($start_time !== '') {
            $query->where('time', '>=', strtotime($start_time.' 00:00:00'));
        }

        if ($end_time !== '') {
            $query->where('time', '<=', strtotime($end_time.' 23:59:59'));
        }

        if ($tx_zt !== 0) {
            switch ($tx_zt) {
                // 待审核
                case 1:
                    $query->where('checked', 0)->where('complete', 0);
                    break;
                // 待打款
                case 2:
                    $query->where('checked', 1)->where('complete', 0);
                    break;
                // 已完成
                case 3:
                    $query->where('checked', 1)->where('complete', 1);
                    break;
                // 打款失败
                case 4:
                    $query->where('checked', 1)->where('complete', 2);
                    break;
                // 审核未通过
                case 5:
                    $query->where('checked', 2)->where('complete', 0);
                    break;
            }
        }

        $list = $query->paginate(25, false, ['query' => request()->param()]);

        $this->assign([
            'list' => $list,
            'page' => $list->render(),
            'pnum' => input('page/d', 1),
        ]);

        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }


    public function info(){
        if(input('tx_id')){
            $shop_id = session('shopsh_id');
            $tx_id = input('tx_id');
            $txs = Db::name('shop_txmx')->where('id',$tx_id)->where('shop_id',$shop_id)->find();
            if($txs){
                $wallets = Db::name('shop_wallet')->where('shop_id',$shop_id)->find();
                $txs['wallet_price'] = $wallets['total_balance'];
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

    /**
     * @deprecated 弃用 使用 lst
     * @return mixed
     * @throws \think\exception\DbException
     */
    public function search(){
        $shop_id = session('shopsh_id');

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

        $where['shop_id'] = $shop_id;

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


    public function index(){
        $shop_id = session('shopsh_id');
        $wallets = Db::name('shop_wallet')->where('shop_id',$shop_id)->find();
        $cards = Db::name('shop_bankcard')->where('shop_id',$shop_id)->field('*')->find();

        //手续费
        $commission = Db::name('config')->where('ename','shoptixianshouxu')->value('value');

        if($wallets && $cards){
            $this->assign('has_pay_pwd',
                (string) Db::name('shop_admin')->where('shop_id', $shop_id)->value('paypwd') !== ''
            );
            $this->assign('wallet', $wallets);
            $this->assign('cards', $cards);
            $this->assign('commission', $commission);
            $this->assign('txje', get_config_value('shopmintixian'));
            return $this->fetch();
        }elseif(!$wallets){
            $this->error('参数错误');
        }elseif(!$cards){
            $this->redirect('shop_bankcard/info');
        }
    }

    public function tixian(){
        if(request()->isPost()){
            $admin_id = session('shopadmin_id');
            $shop_id = session('shopsh_id');
            $paypwd = Db::name('shop_admin')->where('id',$admin_id)->value('paypwd');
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
            $cards = Db::name('shop_bankcard')->where('shop_id',$shop_id)->find();
            switch ($payType){
                case '1':
                    if(empty($cards['name']) || empty($cards['card_number']) || empty($cards['bank_name']) ){
                        datamsg(0,'请先完善银行卡信息');
                    }
                    break;
                default:
                    datamsg(0,'收款方式参数错误');
            }


            $pay_password = input('post.pay_password');
            if($paypwd != md5(md5($pay_password))){
                datamsg(0,'支付密码错误');
            }

            if(!preg_match("/(^[1-9]([0-9]+)?(\\.[0-9]{1,2})?$)|(^(0){1}$)|(^[0-9]\\.[0-9]([0-9])?$)/", input('post.price'))){
                datamsg(0,'提现金额格式错误');
            }
            $price = input('post.price');
            $webconfig = $this->webconfig;
            if($price < $webconfig['shopmintixian']){
                datamsg(0,lang('每次最少提现').$webconfig['shopmintixian']);
            }
            if($price > $webconfig['shopmaxtixian']){
                datamsg(0,lang('每次最多提现').$webconfig['shopmaxtixian']);
            }

            $wallets = Db::name('shop_wallet')->where('shop_id',$shop_id)->find();

            if(!$wallets || $wallets['total_balance'] < $price){
                datamsg(0,lang('您的钱包余额不足，提现失败'));
            }

            $txmxnum = Db::name('shop_txmx')
                ->where('shop_id',$shop_id)
                ->where('checked','<>',2)
                ->where('complete','<>',2)
                ->whereTime('time', 'month')
                ->count();
            if($txmxnum > $webconfig['shoptixiancishu']){
                datamsg(0,'每月最多提现'.$webconfig['shoptixiancishu'].'次');
            }
            $tx_number = 'SHTX'.date('YmdHis').substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
            $txmxs = Db::name('shop_txmx')->where('tx_number',$tx_number)->find();
            if(!$txmxs){
                //优先提取佣金余额
                if ($price <= $wallets['commission']){
                    $deduct = 0;
                    $balance = 0;
                    $commission = $price;
                }else{
                    //手续费
                    $fee_rate = Db::name('config')->where('ename','shoptixianshouxu')->value('value');
                    $deduct = round(($price - $wallets['commission']) * ($fee_rate / 100),2);
                    $balance = $price - $wallets['commission'];
                    $commission = $wallets['commission'];
                }

                // 启动事务
                Db::startTrans();
                try{

                    //创建提现申请记录
                    $txmx_id = Db::name('shop_txmx')->insertGetId([
                        'tx_number'=>$tx_number,
                        'price'=>$price,
                        'currency_symbol'=>'₫',
                        'currency_amount'=>$price,
                        'fee'=>$deduct,
                        'commission'=>$commission,
                        'balance'=>$balance,
                        'time'=>time(),
                        'shop_id'=>$shop_id,
                        'card_number'=>$cards['card_number'],
                        'zs_name'=>$cards['name'],
                        'bank_name'=>$cards['bank_name'],
                        'pay_type'=>1,
                    ]);

                    //扣除商家余额
                    Db::name('shop_wallet')->where('shop_id',$shop_id)->setDec('total_balance',$price);
                    //优先扣除佣金,佣金不够扣除余额
                    if ($wallets['commission'] >= $price){
                        Db::name('shop_wallet')->where('shop_id',$shop_id)->setDec('commission',$price);
                    }else{
                        $reduce = $price - $wallets['commission'];
                        Db::name('shop_wallet')->where('shop_id',$shop_id)->update(['commission'=>0]);
                        Db::name('shop_wallet')->where('shop_id',$shop_id)->setDec('balance',$reduce);
                    }
                    //写入商家财务明细
                    Db::name('shop_detail')->insert([
                        'time' => time(),
                        'de_type' => 2,
                        'zc_type' => 1,
                        'price' => $price,
                        'table' => 'shop_txmx',
                        'table_id' => $txmx_id,
                        'shop_id' => $shop_id,
                        'wat_id' => $wallets['id'],
                        'before_price' => $wallets['total_balance'],
                        'now_price' => $wallets['total_balance']-$price,
                        'balance' => $balance,
                        'commission' => $commission,
                    ]);

                    // 提交事务
                    Db::commit();

                    //提现申请app推送
                    $user_id = Db::name('member')->where('shop_id', $shop_id)->value('id');
                    NotificationService::sendAppNotificationToSellerByUserId([
                        'user_id' => $user_id,
                        'title' => 'Tiến độ xử lý',
                        'body' => 'Yêu cầu của bạn đã được gửi, hệ thống đang trong quá trình xem xét, vui lòng chờ đợi.',
                    ]);

                    $value = array('status'=>1,'mess'=>lang('提现申请成功，平台将尽快处理'));
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    $value = array('status'=>0,'mess'=>lang('申请提现失败'),$e->getMessage());
                }
            }else{
                $value = array('status'=>0,'mess'=>lang('申请提现失败，请重试'));
            }


            return json($value);
        }
    }
}
