<?php
namespace app\supplieradmin\controller;
use app\Service\MailService;
use app\Service\SupplierAmountService;
use think\Db;

class ThApply extends Common{

    public function lst()
    {
        $supplier_id = 0;

        $filter    = input('filter/d', 10, fn($v) => in_array($v, [1, 2, 3, 4, 5]) ? (int)$v : 10);
        $keyword   = input('keyword', '', 'trim');
        $status    = input('status/d', 0);
        $starttime = input('starttime/s', '');
        $endtime   = input('endtime/s', '');

        $query = Db::name('th_apply')->alias('a')
            ->field('a.*,b.user_name,b.phone')
            ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
            ->where('a.supplier_id', $supplier_id)
            ->where('a.is_to_admin', '=', 1)
            ->order('a.apply_time desc');

        switch ($filter) {
            //待平台审核
            case 1:
                $query->where('a.apply_status', 0);
                break;
            //平台已同意
            case 2:
                $query->where('a.apply_status', 1);
                break;
            //平台已拒绝
            case 3:
                $query->where('a.apply_status', 2);
                break;
            //已完成
            case 5:
                $query->where('a.apply_status', 3);
                break;
            //用户已撤销
            case 4:
                $query->where('a.apply_status', 4);
                break;
            //全部
            case 10:
            default:
                break;
        }

        if ($keyword !== '') {
            $query->where('th_number', 'like', "%{$keyword}%");
        }

        if ($status !== 0) {
            $query->where('a.status', $status);
        }

        if ($starttime !== '') {
            $query->where('a.apply_time', '>=', (new \DateTimeImmutable($starttime))->setTime(0, 0, 0)->getTimestamp());
        }

        if ($endtime !== '') {
            $query->where('a.apply_time', '<=', (new \DateTimeImmutable($endtime))->setTime(23, 59, 59)->getTimestamp());
        }

        $list = $query->paginate(self::DEFAULT_PAGE_SIZE, false, ['query' => input()]);

        $this->assign('list', $list);           // 赋值数据集
        $this->assign('page', $list->render()); // 赋值分页输出
        $this->assign('pnum', input('page/d', 1));
        $this->assign('filter', $filter);

        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }
        return $this->fetch('lst');
    }

    //退换申请详情
    public function info(){
        if(input('th_id')){
            $th_id = input('th_id');
            $applys = Db::name('th_apply')->alias('a')
                ->field('a.*,b.user_name,b.phone,c.cate_name')
                ->join('sp_member b','a.user_id = b.id','LEFT')
                ->join('sp_thcate c','a.status = c.id','LEFT')
                ->where('a.id',$th_id)
                ->find();
            if($applys){
                $tuiwulius = array();
                if(in_array($applys['status'], array(2,3)) && $applys['dcfh_status'] == 1){
                    $tuiwulius = Db::name('tui_wuliu')->where('th_id',$applys['id'])->find();
                }
                $wulius = array();
                if($applys['status'] == 3 && $applys['dcfh_status'] == 1 && $applys['sh_status'] == 1){
                    $wulius = Db::name('huan_wuliu')->alias('a')->field('a.*,b.log_name,b.telephone')->join('sp_logistics b','a.ps_id = b.id','LEFT')->where('a.th_id',$th_id)->find();
                }
                $order_goods = Db::name('order_goods')->where('id',$applys['orgoods_id'])->find();
                $thpicres = Db::name('thapply_pic')->where('th_id',$th_id)->select();
                $psres = Db::name('logistics')->where('is_show',1)->field('id,log_name')->order('sort asc')->select();

                $orders = Db::name('order')->alias('a')
                    ->field('a.*,b.user_name,b.phone')
                    ->join('sp_member b','a.user_id = b.id','LEFT')
                    ->where('a.id',$applys['order_id'])
                    ->where('a.supplier_id',0)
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
                $this->assign('tuiwulius',$tuiwulius);
                $this->assign('order_goods',$order_goods);
                $this->assign('thpicres',$thpicres);
                $this->assign('wulius',$wulius);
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

    //商家审核退换申请
    public function checked(){
        if(request()->isPost()){
            if(input('post.th_id')){
                if(input('post.apply_status') && in_array(input('post.apply_status'), array(1,2))){
                    $supplier_id = 0;
                    $th_id = input('post.th_id');
                    $apply_status = input('post.apply_status');
                    $applys = Db::name('th_apply')->where('id',$th_id)->where('supplier_id',$supplier_id)->where('apply_status',6)->find();
                    if($applys){
                        $ordouts = Db::name('order_timeout')->where('id',1)->find();
                        if($applys['status'] == 1){
                            $orders = Db::name('order')->where('id',$applys['order_id'])->where('state',1)->field('id,fh_status')->find();
                            if($orders['fh_status'] == 0 && $apply_status == 2){
                                $value = array('status'=>0,'mess'=>'未发货订单不允许拒绝仅退款申请');
                                return json($value);
                            }
                        }

                        switch ($apply_status){
                            case 1:
                                // 启动事务
                                Db::startTrans();
                                try{
                                    if($applys['status'] == 1){
                                        $shoptui_timeout = time()+$ordouts['shoptui_timeout']*24*3600;
                                        Db::name('th_apply')->update(array('apply_status'=>$apply_status,'agree_time'=>time(),'shoptui_timeout'=>$shoptui_timeout,'id'=>$th_id));
                                    }elseif(in_array($applys['status'], array(2,3))){
                                        $yhfh_timeout = time()+$ordouts['yhfh_timeout']*24*3600;
                                        Db::name('th_apply')->update(array('apply_status'=>2,'agree_time'=>time(),'yhfh_timeout'=>$yhfh_timeout,'id'=>$th_id));
                                    }

                                    if(in_array($applys['status'], array(2,3))){
                                        $th_status = 5;
                                    }elseif($applys['status'] == 1){
                                        $th_status = 6;
                                    }

                                    if(!empty($th_status)){
                                        Db::name('order_goods')->update(array('th_status'=>$th_status,'id'=>$applys['orgoods_id']));
                                    }
                                    // 提交事务
                                    Db::commit();
                                    $value = array('status'=>1,'mess'=>'操作成功');
                                    //发送邮件给用户
                                    $order = Db::name('order')->where('id', $applys['order_id'])->find();
                                    MailService::userSaleAfter($applys, $order['ordernumber'], $apply_status);
                                } catch (\Exception $e) {
                                    // 回滚事务
                                    Db::rollback();
                                    $value = array('status'=>0,'mess'=>'操作失败');
                                }
                                break;
                            case 2:
                                if(input('post.refuse_reason')){
                                    $refude_reason = input('post.refuse_reason');
                                    // 启动事务
                                    Db::startTrans();
                                    try{
                                        $count = Db::name('th_apply')->update(array('apply_status'=>3,'refuse_reason'=>$refude_reason,'refuse_time'=>time(),'id'=>$th_id));
                                        if(in_array($applys['status'], array(2,3))){
                                            $th_status = 4;
                                        }elseif($applys['status'] == 1){
                                            $th_status = 4;
                                        }
                                        if(!empty($th_status)){
                                            Db::name('order_goods')->update(array('th_status'=>$th_status,'id'=>$applys['orgoods_id']));
                                        }
                                        // 提交事务
                                        Db::commit();
                                        $value = array('status'=>1,'mess'=>'操作成功');
                                        //发送邮件给用户
                                        $order = Db::name('order')->where('id', $applys['order_id'])->find();
                                        $applys['refuse_reason'] = $refude_reason;
                                        MailService::userSaleAfter($applys, $order['ordernumber'], $apply_status);
                                    } catch (\Exception $e) {
                                        // 回滚事务
                                        Db::rollback();
                                        $value = array('status'=>0,'mess'=>'操作失败');
                                    }
                                }else{
                                    $value = array('status'=>0,'mess'=>'请填写拒绝原因');
                                    return json($value);
                                }
                                break;
                        }
                    }else{
                        $value = array('status'=>0,'mess'=>'退换申请信息错误，操作失败');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'请选择同意或拒绝');
                }
            }else{
                $value = array('status'=>0,'mess'=>'缺少退换申请信息，操作失败');
            }
            return json($value);
        }
    }

    //商家确认收货
    public function qrshouhuo(){
        if(request()->isPost()){
            if(input('post.th_id')){
                $supplier_id = 0;
                $th_id = input('post.th_id');
                $applys = Db::name('th_apply')
                    ->where('id',$th_id)
                    ->where('supplier_id',$supplier_id)
                    ->where('status','in','2,3')
//                    ->where('apply_status',2)
                    ->where('dcfh_status',1)
                    ->where('sh_status',0)
                    ->find();
                if($applys){
                    $ordouts = Db::name('order_timeout')->where('id',1)->find();

                    if($applys['status'] == 2){
                        $shoptui_timeout = time()+$ordouts['shoptui_timeout']*24*3600;
                        $count = Db::name('th_apply')->update(array('apply_status'=>1,'sh_status'=>1,'sh_time'=>time(),'shoptui_timeout'=>$shoptui_timeout,'id'=>$th_id));
                    }elseif($applys['status'] == 3){
                        $count = Db::name('th_apply')->update(array('sh_status'=>1,'sh_time'=>time(),'id'=>$th_id));
                    }

                    if($count > 0){
                        $value = array('status'=>1,'mess'=>'收货成功');
                    }else{
                        $value = array('status'=>0,'mess'=>'收货失败');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'退换申请信息错误，操作失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'缺少退换申请信息，操作失败');
            }
            return json($value);
        }
    }

    //商家完成退换申请
    public function complete(){
        if(request()->isPost()){
            if(input('post.th_id')){
                $supplier_id = 0;
                $th_id = input('post.th_id');
                $applys = Db::name('th_apply')->where(function ($query) use ($th_id,$supplier_id){
                    $query->where('id',$th_id)->where('supplier_id',$supplier_id)->where('status',1)->where('apply_status',1)->where('shoptui_timeout','gt',time());
                })->whereOr(function ($query) use ($th_id,$supplier_id){
                    $query->where('id',$th_id)->where('supplier_id',$supplier_id)->where('status',2)->where('apply_status',1)->where('dcfh_status',1)->where('sh_status',1)->where('shoptui_timeout','gt',time());
                })->find();

                if($applys){
                    $ordouts = Db::name('order_timeout')->where('id',1)->find();

                    $orgoods = Db::name('order_goods')->where('id',$applys['orgoods_id'])->field('goods_id,goods_attr_id')->find();
                    if($orgoods){
                        // 启动事务
                        Db::startTrans();
                        try{
                            Db::name('th_apply')->update(array('apply_status'=>4,'com_time'=>time(),'id'=>$th_id));
                            $ordergoods = Db::name('order_goods')
                                ->where('id','neq',$applys['orgoods_id'])
                                ->where('order_id',$applys['order_id'])
                                ->where('th_status','in','0,1,2,3,5,6')
                                ->field('id')
                                ->find();
                            $orders = Db::name('order')->where('id',$applys['order_id'])->find();
                            if(!$ordergoods){
                                Db::name('order_goods')->update(array('th_status'=>6,'id'=>$applys['orgoods_id']));

//                                if($orders){
//                                    Db::name('order')->where('id',$applys['order_id'])->update(array('order_status'=>2,'shouhou'=>1,'can_time'=>time()));
//                                    if($orders['coupon_id']){
//                                        Db::name('member_coupon')->where('user_id',$orders['user_id'])->where('coupon_id',$orders['coupon_id'])->where('is_sy',1)->where('supplier_id',$orders['supplier_id'])->update(array('is_sy'=>0));
//                                    }
//                                }
                            }else{

                                $ordergoodres = Db::name('order_goods')->where('id','neq',$applys['orgoods_id'])->where('order_id',$applys['order_id'])->where('th_status','in','1,2,3,5,6,7')->field('id')->find();
                                Db::name('order_goods')->update(array('th_status'=>4,'id'=>$applys['orgoods_id']));

                                if($ordergoodres){
                                    $shouhou = 1;
                                }else{
                                    $shouhou = 0;
                                }

                                if($shouhou == 0){
                                    $orders = Db::name('order')->where('id',$applys['order_id'])->find();
                                    if($orders){
                                        $zdsh_time = time()+$ordouts['zdqr_sh_time']*24*3600;
                                        Db::name('order')->where('id',$applys['order_id'])->update(array('shouhou'=>0,'zdsh_time'=>$zdsh_time));
                                    }
                                }
                            }
                            //余额支付
                            if($orders['zf_type'] !== 3){
                                //TODO 处理用户钱包及明细
                                //将订单金额退还到会员的余额
                                $memberInfo = Db::name('member')->where(['id'=>$orders['user_id']])->find();
                                Db::name('balance_record')->insert([
                                    'create_time' => time(),
                                    'uid' => $memberInfo['id'],
                                    'amount' => $orders['total_price'],
                                    'old_balance' => $memberInfo['balance'],
                                    'new_balance' => $memberInfo['balance']+$orders['total_price'],
                                    'status' => 1,
                                    'type' => 2,
                                    'table' => 'th_apply',
                                    'table_id' => $th_id,
                                ]);
                                Db::name('member')->where(['id'=>$orders['user_id']])->update(['balance'=>$memberInfo['balance']+$orders['total_price']]);

                                //TODO 处理商家钱包及明细
                                //将订单采购金额退还到商家余额
                                if($orders['is_send_out']==0){
                                    $shop_wallet = Db::name('shop_wallet')->where(['shop_id'=>$orders['shop_id']])->find();
                                    $order_purchase = Db::name('order_purchase')->where(['shop_id'=>$orders['shop_id'],'order_id'=>$orders['id']])->find();
                                    $shop_detail = Db::name('shop_detail')->where(['shop_id'=>$orders['shop_id'],'zc_type'=>2,'table'=>'order_purchase','table_id'=>$order_purchase['id']])->find();
                                    if($shop_detail){
                                        Db::name('shop_detail')->insert([
                                            'time' => time(),
                                            'de_type' => 1,
                                            'sr_type' => 3,
                                            'price' => $shop_detail['price'],
                                            'table' => 'th_apply',
                                            'table_id' => $th_id,
                                            'shop_id' => $orders['shop_id'],
                                            'wat_id' => $shop_wallet['id'],
                                            'before_price' => $shop_wallet['total_balance'],
                                            'now_price' => $shop_wallet['total_balance']+$shop_detail['price'],

                                        ]);
                                        Db::name('shop_wallet')->where(['id'=>$shop_wallet['id']])->update([
                                            'total_balance'=>$shop_wallet['total_balance']+$shop_detail['price'],
                                            'balance'=>$shop_wallet['balance']+$shop_detail['price']
                                        ]);
                                    }

                                    //将订单采购金额退还到采购平台账户余额
                                    $userInfo = Db::name('user')->where(['shop_id'=>$orders['shop_id']])->find();
                                    $user_balance = Db::name('user_balance')
                                        ->where([
                                            'uid'=>$userInfo['id'],
                                            'status'=>2,
                                            'type'=>7,
                                            'table'=>'order_purchase',
                                            'table_id'=>$order_purchase['id']
                                        ])
                                        ->find();
                                    if($user_balance){
                                        Db::name('user_balance')->insert([
                                            'uid' => $userInfo['id'],
                                            'amount' => $user_balance['amount'],
                                            'old_balance' => $userInfo['balance'],
                                            'new_balance' => $userInfo['balance']+$user_balance['amount'],
                                            'status' => 1,
                                            'type' => 2,
                                            'table' => 'th_apply',
                                            'table_id' => $th_id,
                                            'create_time' => time(),

                                        ]);
                                        Db::name('user')->where(['id'=>$userInfo['id']])->update([
                                            'balance'=>$userInfo['balance']+$user_balance['amount']
                                        ]);
                                    }
                                }
                            }

                            //添加平台资金记录
                            SupplierAmountService::storeAmountLog(-$orders['total_price'], '售后退款', $orders['user_id'], 'refund');
                            // 提交事务
                            Db::commit();
                            $value = array('status'=>1,'mess'=>'确认完成成功');
                        } catch (\Exception $e) {
                            // 回滚事务
                            Db::rollback();
                            $value = array('status'=>0,'mess'=>'操作失败',$e->getMessage());
                        }
                    }else{
                        $value = array('status'=>0,'mess'=>'找不到相关退换商品');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'退换申请信息错误，操作失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'缺少退换申请信息，操作失败');
            }
            return json($value);
        }
    }

    //保存物流信息
    public function savewuliu(){
        if(request()->isPost()){
            if(input('post.ps_id') && input('post.psnum') && input('post.th_id')){
                $supplier_id = session('suppliersh_id');
                $ps_id = input('post.ps_id');
                $psnum = input('post.psnum');
                $th_id = input('post.th_id');
                $wuliu_infos = Db::name('huan_wuliu')->where('psnum',$psnum)->find();
                if(!$wuliu_infos){
                    $logs = Db::name('logistics')->where('id',$ps_id)->find();
                    $applys = Db::name('th_apply')->where('id',$th_id)->where('supplier_id',$supplier_id)->where('thfw_id',3)->where('apply_status',1)->where('dcfh_status',1)->where('sh_status',1)->field('id')->find();
                    if($logs){
                        if($applys){
                            $wulius = Db::name('huan_wuliu')->where('th_id',$th_id)->find();
                            if($wulius){
                                $count = Db::name('huan_wuliu')->update(array('ps_id'=>$ps_id,'psnum'=>$psnum,'id'=>$wulius['id']));
                                if($count !== false){
                                    $value = array('status'=>1,'mess'=>'保存成功');
                                }else{
                                    $value = array('status'=>0,'mess'=>'保存失败');
                                }
                            }else{
                                $lastId = Db::name('huan_wuliu')->insertGetId(array('ps_id'=>$ps_id,'psnum'=>$psnum,'th_id'=>$th_id));
                                if($lastId){
                                    $value = array('status'=>1,'mess'=>'保存成功');
                                }else{
                                    $value = array('status'=>0,'mess'=>'保存失败');
                                }
                            }
                        }else{
                            $value = array('status'=>0,'mess'=>'退换申请信息错误，保存失败');
                        }
                    }else{
                        $value = array('status'=>0,'mess'=>'物流信息错误，保存失败');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'运单号已存在');
                }
            }else{
                $value = array('status'=>0,'mess'=>'请完善物流信息，保存失败');
            }
            return json($value);
        }
    }

    public function fachu(){
        if(request()->isPost()){
            if(input('post.th_id')){
                $supplier_id = session('shopsh_id');
                $th_id = input('post.th_id');
                $applys = Db::name('th_apply')->where('id',$th_id)->where('supplier_id',$supplier_id)->where('thfw_id',3)->where('apply_status',1)->where('dcfh_status',1)->where('sh_status',1)->where('fh_status',0)->field('id')->find();
                if($applys){
                    $ordouts = Db::name('order_timeout')->where('id',1)->find();

                    $wulius = Db::name('huan_wuliu')->where('th_id',$th_id)->find();
                    if($wulius){
                        $yhshou_timeout  = time()+$ordouts['yhshou_timeout']*24*3600;
                        $count = Db::name('th_apply')->update(array('fh_status'=>1,'fh_time'=>time(),'yhshou_timeout'=>$yhshou_timeout,'id'=>$th_id));
                        if($count > 0){
                            $value = array('status'=>1,'mess'=>'发货成功');
                        }else{
                            $value = array('status'=>0,'mess'=>'发货失败');
                        }
                    }else{
                        $value = array('status'=>0,'mess'=>'请先保存物流信息，发货失败');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'找不到相关退换申请，发货失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'缺少订单信息，发货失败');
            }
            return json($value);
        }
    }

    public function search(){
        $supplier_id = session('shopsh_id');

        if(input('post.keyword') != ''){
            cookie('shopth_keyword',input('post.keyword'),7200);
        }else{
            cookie('shopth_keyword',null);
        }

        if(input('post.thfw_id') != ''){
            cookie("shopthfw_id", input('post.thfw_id'), 7200);
        }

        if(input('post.th_status') != ''){
            cookie("shopth_status", input('post.th_status'), 7200);
        }

        if(input('post.starttime') != ''){
            $shopthstarttime = strtotime(input('post.starttime'));
            cookie('shopthstarttime',$shopthstarttime,7200);
        }

        if(input('post.endtime') != ''){
            $shopthendtime = strtotime(input('post.endtime'));
            cookie('shopthendtime',$shopthendtime,7200);
        }

        $where = array();
        $where['a.supplier_id'] = $supplier_id;

        if(cookie('shopthfw_id') != ''){
            $thfw_id = (int)cookie('shopthfw_id');
            if($thfw_id != 0){
                switch($thfw_id){
                    //仅退款
                    case 1:
                        $where['a.thfw_id'] = 1;
                        break;
                        //退货退款
                    case 2:
                        $where['a.thfw_id'] = 2;
                        break;
                        //换货
                    case 3:
                        $where['a.thfw_id'] = 3;
                        break;
                }
            }
        }

        if(cookie('shopth_status') != ''){
            $th_status = cookie('shopth_status');
            if($th_status != 0){
                switch($th_status){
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

        if(cookie('shopthendtime') && cookie('shopthstarttime')){
            $where['a.apply_time'] = array(array('egt',cookie('shopthstarttime')), array('lt',cookie('shopthendtime')));
        }

        if(cookie('shopthstarttime') && !cookie('shopthendtime')){
            $where['a.apply_time'] = array('egt',cookie('shopthstarttime'));
        }

        if(cookie('shopthendtime') && !cookie('shopthstarttime')){
            $where['a.apply_time'] = array('lt',cookie('shopthendtime'));
        }

        if(cookie('shopth_keyword')){
            $keyword = cookie('shopth_keyword');
            $where['a.th_number'] = ['like', "%{$keyword}%"];
        }
        $list = Db::name('th_apply')->alias('a')->field('a.id,a.th_number,a.tui_price,apply_status,apply_time,b.user_name,b.phone,c.cate_name')->join('sp_member b','a.user_id = b.id','LEFT')->join('sp_thcate c','a.thfw_id = c.id','LEFT')->where($where)->order('a.apply_time desc')->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $search = 1;

        if(cookie('shopthstarttime')){
            $this->assign('starttime',cookie('shopthstarttime'));
        }

        if(cookie('shopthendtime')){
            $this->assign('endtime',cookie('shopthendtime'));
        }

        if(cookie('shopth_keyword')){
            $this->assign('keyword',cookie('shopth_keyword'));
        }

        if(cookie('shopth_status') != ''){
            $this->assign('th_status',cookie('shopth_status'));
        }

        if(cookie('shopthfw_id') != ''){
            $this->assign('thfw_id',cookie('shopthfw_id'));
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
