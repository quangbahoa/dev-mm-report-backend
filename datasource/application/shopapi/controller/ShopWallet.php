<?php

namespace app\shopapi\controller;

use app\api\model\GoodsOption;
use app\Service\BankCardService;
use app\Service\Notification\NotificationService;
use app\Service\ShopWalletService;
use think\Db;
use function app\internal\moneyFormatAmount;
use function app\internal\moneyFormatAmounts;

class ShopWallet extends Common{

    //我的钱包
    public function info()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        // 余额
        $data['balance'] = Db::name('shop_wallet')->where('shop_id', $shopId)->value('total_balance');
        // 是否设置支付密码
        $data['has_pay_pwd'] = (string)Db::name('shop_admin')->where('shop_id', $shopId)->value('paypwd') !== '';
        // 采购平台余额
        // $data['third_balance'] = Db::name('user')->where('shop_id', $shopId)->value('balance') ?: 0;
        $thirdUser = Db::name('user')->where('shop_id', $shopId)->field(['balance', 'paypwd'])->find();
        $data['third_balance'] = $thirdUser['balance'] ?? 0;
        $data['third_has_pay_pwd'] = isset($thirdUser['paypwd']) && (string)$thirdUser['paypwd'] !== '';
        unset($thirdUser);

        //银行卡数量
        $data['bank'] = Db::name('shop_bankcard')->where('shop_id',$shopId)->count();

        //账户明细
        $data['list'] = Db::name('shop_detail')
            ->field('de_type,zc_type,sr_type,price,table_id,table,remark,source')
            ->where('shop_id',$shopId)
            ->order('time','DESC')
            ->limit(10)
            ->select();
        if (!empty($data['list'])){
            foreach ($data['list'] as &$v){
                if ($v['sr_type'] == 1){
                    $title = '订单收入';
                }elseif ($v['sr_type'] == 2){
                    $title = '佣金';
                }elseif ($v['sr_type'] == 3){
                    $title = '平台退款';
                }elseif ($v['sr_type'] == 5){
                    $title = '后台充值';
                }elseif ($v['sr_type'] == 6){
                    $title = '提现驳回';
                }elseif ($v['sr_type'] == 7){
                    $title = '打款失败';
                }elseif ($v['zc_type'] == 1){
                    $title = '余额提现';
                }elseif ($v['zc_type'] == 2){
                    $title = '采购发货扣款';
                }elseif ($v['zc_type'] == 3){
                    $title = '超时发货处罚金';
                }
                $v['title'] = $title;
                if ($v['zc_type'] == 2 && $v['source'] == ''){
                    $v['title'] = lang($title).'  '.Db::name($v['table'])->alias('a')
                            ->join('order_goods b','a.order_id = b.order_id')
                            ->where('a.id',$v['table_id'])
                            ->value('b.goods_name');
                }
                unset($v['table'],$v['table_id']);

                if ($v['source'] != ''){
                    $v['title'] = lang($v['source']);
                }
            }
        }

        datamsg(200,'成功',set_lang($data));
    }

    //账户明细
    public function lst(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $size = input('param.size') ?  input('param.size') : 10;
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        if(!input('post.date')){
            datamsg(400,'参数错误');
        }
        $date = input('post.date');//年月
        $start = strtotime($date . '-01 00:00:00');
        $end = strtotime($date . '-' . date('t',$start) . ' 23:59:59');

        $filter = input('post.filter');
        if(!$filter || !in_array($filter, [1,2,3,4,5,6])){
            $filter = 1;
        }

        switch($filter){
            case 1://全部
                $where = [];
                break;
            case 2://订单收入
                $where['sr_type'] = 1;
                break;
            case 3://采购扣款
                $where['zc_type'] = 2;
                break;
            case 4://提现
                $where['zc_type'] = 1;
                break;
            case 5://佣金
                $where['sr_type'] = 2;
                break;
            case 6://采购退款
                $where['sr_type'] = 3;
                break;
        }

        $list = Db::name('shop_detail')
            ->field('id,de_type,zc_type,sr_type,price,table,table_id,time,remark,source')
            ->where('shop_id',$shopId)
            ->where($where)
            ->where('time','between',[$start,$end])
            ->order('id','desc')
            ->paginate($size)
            ->each(function ($v){
                if ($v['source'] != ''){
                    $v['title'] = lang($v['source']);
                    $column = ShopWalletService::getWalletLogOrderNoColumnName($v['table']);
                    if ($column != ''){
                        $v['form'] = Db::name($v['table'])->where('id', $v['table_id'])->value($column);
                    }else{
                        $v['form'] = '';
                    }
                }
                else if ($v['sr_type'] == 1){
                    $v['title'] = '订单收入';
                    $v['from'] = Db::name($v['table'])->alias('a')
                        ->join('order b','a.order_id = b.id')
                        ->join('member c','b.user_id = c.id')
                        ->where('a.id',$v['table_id'])
                        ->value('b.ordernumber');
                }elseif ($v['sr_type'] == 2){
                    $v['title'] = '佣金';
                    $v['from'] = Db::name($v['table'])->alias('a')
                        ->join('shops c','a.from_shop_id = c.id')
                        ->where('a.id',$v['table_id'])
                        ->value('c.shop_name');
                }elseif ($v['sr_type'] == 3){
                    $v['title'] = '采购退款';
                    $v['from'] = Db::name($v['table'])->alias('a')
                        ->join('order_goods b','a.order_id = b.order_id')
                        ->where('a.id',$v['table_id'])
                        ->value('b.goods_name');
                }elseif ($v['sr_type'] == 5){
                    $v['title'] = '后台充值';
                }elseif ($v['sr_type'] == 6){
                    $v['title'] = '提现驳回';
                    $v['from'] = Db::name($v['table'])->alias('a')
                        ->where('a.id',$v['table_id'])
                        ->value('a.tx_number');
                }elseif ($v['sr_type'] == 7){
                    $v['title'] = '打款失败';
                    $v['from'] = Db::name($v['table'])->alias('a')
                        ->where('a.id',$v['table_id'])
                        ->value('a.tx_number');
                }elseif ($v['zc_type'] == 1){
                    $v['title'] = '余额提现';
                    $bank = Db::name($v['table'])->where('id',$v['table_id'])->find();
                    $v['from'] = $bank['bank_name'] . '(' . $bank['card_number'] . ')';
                }elseif ($v['zc_type'] == 2){
                    $v['title'] = '采购发货扣款';
                    $v['from'] = Db::name($v['table'])->alias('a')
                        ->join('order_goods b','a.order_id = b.order_id')
                        ->where('a.id',$v['table_id'])
                        ->value('b.goods_name');
                }elseif ($v['zc_type'] == 3){
                    $v['title'] = '超时发货处罚金';
                    $v['from'] = Db::name($v['table'])->alias('a')
                        ->join('order_goods b','a.id = b.order_id')
                        ->where('a.id',$v['table_id'])
                        ->value('a.ordernumber');
                }
                unset($v['table'],$v['table_id']);

                // 金额格式化
                $v['remark_format'] = moneyFormatAmount($v['remark']);
                return $v;
            });

        //收入
        $data['income'] = Db::name('shop_detail')
            ->where(['shop_id'=>$shopId,'de_type'=>1])
            ->where('time','between',[$start,$end])
            ->sum('price');
        //支出
        $data['pay'] = Db::name('shop_detail')
            ->where(['shop_id'=>$shopId,'de_type'=>2])
            ->where('time','between',[$start,$end])
            ->sum('price');

        // 金额格式化
        $data = array_merge($data, moneyFormatAmounts(
            array_intersect_key($data, array_flip(['income', 'pay']))
        ));

        datamsg(200, '成功', set_lang(['count' => $data, 'list' => $list]));
    }

    //账户明细详情
    public function detail(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if(!input('post.id')){
            datamsg(400,'参数错误');
        }

        $info = Db::name('shop_detail')
            ->field('id,de_type,zc_type,sr_type,price,table,table_id,time,balance,commission,before_price,now_price,remark')
            ->where(['id'=>input('post.id'),'shop_id'=>$shopId])
            ->find();
        $info['refund_number'] = 0;
        if (in_array($info['zc_type'],[2]) || in_array($info['sr_type'],[1,3])){
            //TODO 暂时修改
            if ($info['table'] == 'stock_up_order'){
                $order = Db::name('stock_up_order')->where('id', $info['table_id'])->find();
                $goods = Db::name('goods')->where('id', $order['goods_id'])->find();
            }else{
                $goods = Db::name($info['table'])->alias('a')
                    ->join('order b','b.id = a.order_id')
                    ->join('order_goods c','c.order_id = a.order_id')
                    ->join('member d','d.id = b.user_id')
                    ->join('goods e','e.id = c.goods_id')
                    ->field('c.goods_name,d.user_name,c.price,e.shop_price,e.cost_price,b.addtime,b.ordernumber,b.fine,b.supplier_id,e.shop_id,e.hasoption,c.goods_id,c.goods_attr_id')
                    ->where('a.id',$info['table_id'])
                    ->find();
                if ($goods['hasoption'] == 1) {
                    $goods_options = (new GoodsOption())->getGoodsOption($goods['goods_id'], $goods['goods_attr_id']);
                    $goods['shop_price'] = $goods_options['shop_price'];
                    $goods['cost_price'] = $goods_options['cost_price'];
                }
            }

            if ($goods['shop_id'] == 0){
                $goods['cost_price'] = $goods['shop_price'];
                unset($goods['shop_price'],$goods['shop_price'],$goods['shop_id']);
            }
            if (in_array($info['sr_type'], [3])) {  //退款收入
                $order_after_sale = Db::name('order_after_sale')->where(['id' => $info['table_id']])->find();
                if ($order_after_sale != null) {
                    $info['refund_number'] = $order_after_sale['goods_quantity'];
                }
            }
        }
        if (in_array($info['zc_type'],[3])){
            $goods = Db::name($info['table'])->alias('a')
                ->join('order_goods c','c.order_id = a.id')
                ->join('member d','d.id = a.user_id')
                ->join('goods e','e.id = c.goods_id')
                ->field('c.goods_name,d.user_name,c.price,e.shop_price,e.cost_price,a.addtime,a.ordernumber,a.fine,a.supplier_id,e.shop_id,e.hasoption,c.goods_id,c.goods_attr_id')
                ->where('a.id',$info['table_id'])
                ->find();
            if ($goods['hasoption'] == 1) {
                $goods_options = (new GoodsOption())->getGoodsOption($goods['goods_id'], $goods['goods_attr_id']);
                $goods['shop_price'] = $goods_options['shop_price'];
                $goods['cost_price'] = $goods_options['cost_price'];
            }
            $goods['fine'] = $info['price'];
            if ($goods['shop_id'] == 0){
                $goods['cost_price'] = $goods['shop_price'];
                unset($goods['shop_price'],$goods['shop_price'],$goods['shop_id']);
            }
        }
        if (in_array($info['sr_type'],[2])){
            $goods = Db::name($info['table'])->alias('a')
                ->join('shops b','b.id = a.from_shop_id')
                ->field('a.*,b.shop_name')
                ->where('a.id',$info['table_id'])
                ->find();
        }
        $info['goods'] = !empty($goods) ? $goods : [];
        unset($info['table'],$info['table_id']);

        // 金额格式化
        $info = array_merge($info, moneyFormatAmounts(
            array_intersect_key($info, array_flip(['before_price', 'now_price', 'remark']))
        ));
        if (isset($info['goods']['fine'])) {
            $info['goods']['fine_format'] = moneyFormatAmount($info['goods']['fine']);
        }
        if (isset($info['goods']['cost_price'])) {
            $info['goods']['cost_price_format'] = moneyFormatAmount($info['goods']['cost_price']);
        }

        datamsg(200,'成功',set_lang($info));
    }

    //账户提现
    public function cash()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $info                  = Db::name('shop_wallet')->where('shop_id', $shopId)->find();
        $data['total_balance'] = $info['total_balance'];//账户总额
        $data['free']          = $info['commission'];   //免手续费提现额度
        //手续费
        $data['commission']  = Db::name('config')->where('ename', 'shoptixianshouxu')->value('value');
        $data['has_pay_pwd'] = (string) Db::name('shop_admin')->where('shop_id', $shopId)->value('paypwd') !== '';

        datamsg(200, '成功', set_lang($data));
    }

    //提现提交
    public function withdraw(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.type') || !in_array(input('post.type'),[1,2])){
            datamsg(400,'参数错误');
        }
        if (!input('post.amount')){
            datamsg(400,'参数错误');
        }

        $type = input('post.type');//1,弹窗提醒;2,确认提交
        $currency_amount = input('post.amount');
        $amount = $this->getMainCurrencyPrice($currency_amount,$this->currency);

        $webconfig = $this->webconfig;
        if($amount < $webconfig['shopmintixian']){
            datamsg(400,'每次最少提现'.$webconfig['shopmintixian']);
        }
        if($amount > $webconfig['shopmaxtixian']){
            datamsg(400,'每次最多提现'.$webconfig['shopmaxtixian']);
        }

        $txmxnum = Db::name('shop_txmx')
            ->where('shop_id',$shopId)
            ->where('checked','<>',2)
            ->where('complete','<>',2)
            ->whereTime('time', 'month')
            ->count();
        if($txmxnum > $webconfig['shoptixiancishu']){
            datamsg(400,'每月最多提现'.$webconfig['shoptixiancishu'].'次');
        }

        $info = Db::name('shop_wallet')->where('shop_id',$shopId)->find();
        if ($amount > $info['total_balance']){
            datamsg(400,'余额不足');
        }

        $free = $info['commission'];//免费额度为佣金余额
        //优先提取佣金余额
        if ($amount <= $info['commission']){
            $free = $amount;
            $deduct = 0;
        }else{
            //手续费
            $commission = Db::name('config')->where('ename','shoptixianshouxu')->value('value');
            $deduct = round(($amount - $info['commission']) * ($commission / 100),2);
        }

        if ($type == 1){
            datamsg(200,'成功',['free'=>$free,'deduct'=>$deduct]);
        }else{
            if (!input('post.bank_id')){
                datamsg(400,'参数错误');
            }
            $bank = Db::name('shop_bankcard')->where(['id'=>input('post.bank_id'),'shop_id'=>$shopId])->find();
            if (empty($bank)){
                datamsg(400,'信息错误');
            }

            $password = input('post.password');//支付密码
            $shop_info = Db::name('shop_admin')->where('shop_id',$shopId)->find();
            if ($shop_info['paypwd'] === '') {
                datamsg(400,'请先设置支付密码');
            }
            if ($shop_info['paypwd'] != pwdEncrypt($password)){
                datamsg(400,'支付密码错误');
            }

            $shopWalletRow=Db::name('shop_wallet')->where('shop_id',$shopId)->find();

            // 启动事务
            Db::startTrans();
            try {
                //扣除商家余额
                Db::name('shop_wallet')->where('shop_id',$shopId)->setDec('total_balance',$amount);
                //优先扣除佣金,佣金不够扣除余额
                if ($info['commission'] >= $amount){
                    Db::name('shop_wallet')->where('shop_id',$shopId)->setDec('commission',$amount);
                    $commission = $amount;
                    $balance = 0;
                    $fee = 0;
                }else{
                    $reduce = $amount - $info['commission'];
                    Db::name('shop_wallet')->where('shop_id',$shopId)->update(['commission'=>0]);
                    Db::name('shop_wallet')->where('shop_id',$shopId)->setDec('balance',$reduce);
                    $commission = $info['commission'];
                    $balance = $reduce;
                    //手续费
                    $fee_rate = Db::name('config')->where('ename','shoptixianshouxu')->value('value');
                    $fee = round($reduce * ($fee_rate / 100),2);
                }

                $tx_number = 'SHTX'.date('YmdHis').substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
                //创建提现申请记录
                $shopTxmxId=Db::name('shop_txmx')->insertGetId([
                    'tx_number'=>$tx_number,
                    'price'=>$amount,
                    'currency_symbol'=>$this->currency,
                    'currency_amount'=>$currency_amount,
                    'fee'=>$fee,
                    'balance'=>$balance,
                    'commission'=>$commission,
                    'time'=>time(),
                    'shop_id'=>$shopId,
                    'card_number'=>$bank['card_number'],
                    'zs_name'=>$bank['name'],
                    'bank_name'=>$bank['bank_name'],
                    'pay_type'=>1,
                ]);

                //写入商家财务明细
                Db::name('shop_detail')->insert([
                    'time' => time(),
                    'zc_type'=>1,
                    'de_type' => 2,
                    'price' => $amount,
                    'table' => 'shop_txmx',
                    'table_id' => $shopTxmxId,
                    'shop_id' => $shopId,
                    'wat_id' => $shopWalletRow['id'],
                    'before_price' => $shopWalletRow['total_balance'],
                    'now_price' => $shopWalletRow['total_balance'] - $amount,
                    'balance' => $balance,
                    'commission' => $commission,
                ]);


                Db::commit();

                //提现申请app推送
                $user_id = Db::name('member')->where('shop_id', $shopId)->value('id');
                NotificationService::sendAppNotificationToSellerByUserId([
                    'user_id' => $user_id,
                    'title' => 'Tiến độ xử lý',
                    'body' => 'Yêu cầu của bạn đã được gửi, hệ thống đang trong quá trình xem xét, vui lòng chờ đợi.',
                ]);
                datamsg(200, '成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(400, '失败');
            }
        }
    }

    //提现明细
    public function withdraw_lst(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $size = input('param.size') ?  input('param.size') : 10;
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        if(!input('post.date')){
            datamsg(400,'参数错误');
        }
        $date = input('post.date');//年月
        $start = strtotime($date . '-01 00:00:00');
        $end = strtotime($date . '-' . date('t',$start) . ' 23:59:59');

        $list = Db::name('shop_txmx')
            ->field('id,price,time,checked,card_number,bank_name,refuse')
            ->where('shop_id',$shopId)
            ->where('time','between',[$start,$end])
            ->order('time','desc')
            ->paginate($size);

        $count = Db::name('shop_txmx')
            ->where('shop_id',$shopId)
            ->where('time','between',[$start,$end])
            ->sum('price');

        datamsg(200, '成功', [
            'count'        => $count,
            'count_format' => moneyFormatAmount($count),
            'list'         => $list
        ]);
    }

    //提现明细详情
    public function withdraw_detail(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if(!input('post.id')){
            datamsg(400,'参数错误');
        }

        $info = Db::name('shop_txmx')
            ->field('id,tx_number,price,time,checked,card_number,bank_name,refuse')
            ->where(['id'=>input('post.id'),'shop_id'=>$shopId])
            ->find();
        datamsg(200,'成功',set_lang($info));
    }

    //我的银行卡
    public function bank(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $list = Db::name('shop_bankcard')
            ->field('id,name,card_number,bank_name')
            ->where('shop_id',$shopId)
            ->select();
        datamsg(200,'成功',set_lang($list));
    }

    //可选银行列表
    public function bank_lst(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $list['bank_list'] = BankCardService::getBankList(BankCardService::CLIENT_SELLER);
        $apply_info = Db::name('apply_info')->where(['shop_id'=>$shopId])->find();
        $list['bank_card_name'] = $apply_info['contacts']?$apply_info['contacts']:$apply_info['faren_name'];
        datamsg(200,'成功',set_lang($list));
    }

    //银行卡信息
    public function gtBankInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        if (!input('post.id')){
            datamsg(400,'参数错误');
        }
        $bankCard = Db::name('shop_bankcard')->where('shop_id',$shopId)->find();
        datamsg(200,'成功',set_lang($bankCard));
    }

    //添加银行卡
    public function add_bank(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.name') || !input('post.card_number') || !input('post.bank_name')){
            datamsg(400,'参数错误');
        }

        $paypwd = Db::name('shop_admin')->where('id', $tokenRes['shop_admin_id'])->value('paypwd');
        if (empty($paypwd)) {
            datamsg(400, '您还未设置支付密码');
        }
        $paypwdPost = trim(input('post.paypwd'));
        if (empty($paypwdPost)) {
            datamsg(400, '支付密码不能为空');
        }
        if (md5($paypwdPost) != $paypwd) {
            datamsg(400, '支付密码错误');
        }
        $bank = Db::name('bank')->where('title',input('post.bank_name'))->find();
        if (empty($bank)){
            datamsg(400, '找不到相关信息');
        }
        $result = BankCardService::checkCardNumber(input('post.card_number'), $bank);
        if ($result !== true){
            datamsg(400, $result);
        }
        $bank_card_id = input('post.id');
//        $is_set = Db::name('shop_bankcard')
//            ->where(['shop_id'=>$shopId,'card_number'=>input('post.card_number')])
//            ->find();
//        if ($is_set ){
//            datamsg(400, '已添加');
//        }
        $country_code = trim(input('post.country_code'));
        if (empty($country_code)) {
            datamsg(400, '请选择国家');
        }
        $telephone = trim(input('post.telephone'));
        if (empty($telephone)) {
            datamsg(400, '请填写联系电话');
        }

        $telephone = phoneCheck($telephone, $country_code);
        if ($telephone === false) {
            datamsg(400, "电话号码格式错误");
        }

        if($bank_card_id){
            Db::name('shop_bankcard')->where(['id'=>$bank_card_id])->update([
                'name'=>input('post.name'),
                'card_number'=>input('post.card_number'),
                'bank_name'=>input('post.bank_name'),
                'country_code' => $country_code,
                'telephone' => $telephone,
                'bank_id'=>$bank['id'],
                'shop_id'=>$shopId
            ]);
        }else{
            Db::name('shop_bankcard')->insert([
                'name'=>input('post.name'),
                'card_number'=>input('post.card_number'),
                'bank_name'=>input('post.bank_name'),
                'bank_id'=>$bank['id'],
                'country_code' => $country_code,
                'telephone' => $telephone,
                'shop_id'=>$shopId
            ]);
        }

        datamsg(200,'成功');

    }

    //解除绑定银行卡
    public function remove_bank(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.id')){
            datamsg(400,'参数错误');
        }
        $re = Db::name('shop_bankcard')->where(['id'=>input('post.id'),'shop_id'=>$shopId])->delete();
        if ($re){
            datamsg(200,'成功');
        }else{
            datamsg(200,'失败');
        }
    }
}
