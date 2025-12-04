<?php

namespace app\shopapi\controller;

use app\shopapi\validate\PurchasePayPWD;
use think\Db;
use function app\internal\moneyFormatAmounts;

class Purchase extends Common{

    //查询是否授权
    public function check(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $user = Db::name('user')->where('shop_id',$shopId)->find();
        $data['check'] = empty($user) ? 0 : 1;
        datamsg(200,'成功',$data);
    }

    //确认授权第三方货源
    public function power(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        //判断是否授权采购平台
        if (Db::name('user')->where('shop_id',$shopId)->count() > 0) {
            datamsg(400,'已授权');
        }

        $info = Db::name('shop_admin')->alias('a')
            ->join('member b','a.user_id=b.id','LEFT')
            ->field('a.id,a.country_code,a.phone,a.password,a.paypwd,b.user_name,b.email')
            ->where('a.shop_id',$shopId)
            ->find();

        $user = Db::name('user')->where('country_code', (string)$info['country_code'])->where('phone',$info['phone'])->find();
        if ($user !== null && (int)$user['shop_id'] !== 0) {
            datamsg(400, '手机号已存在');
        }

        if ($user !== null) {
            Db::name('user')
                ->where('id', $user['id'])
                ->update([
                    'shop_id'       => $shopId,
                    'shop_admin_id' => $info['id'],
                ]);

            return ['status' => 1, 'mess' => '授权成功'];
        }

        // 判断 email 是否已经存在
        $email = Db::name('user')->where('email', $info['email'])->count() > 0
            ? ''
            : $info['email'];

        //创建采购平台用户
        $re = Db::name('user')->insert([
            'user_name'     => $info['user_name'],
            'email'         => $email,
            'country_code'  => (string)$info['country_code'],
            'phone'         => $info['phone'],
            'password'      => $info['password'],
            'paypwd'        => $info['paypwd'],
            'shop_id'       => $shopId,
            'shop_admin_id' => $info['id'],
            'regtime'       => time(),
        ]);
        $re ? datamsg(200, '成功') : datamsg(400, '失败');
    }

    //第三方货源账户信息
    public function info(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $info = Db::name('user')
            ->field('user_name,email,balance')
            ->where('shop_id',$shopId)
            ->find();
        datamsg(200,'成功',$info);
    }

    //更改密码/支付密码
    public function paypwd()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $user = Db::name('user')->where('shop_id',$shopId)->find();
        if ($user === null) {
            datamsg(400, '请求方式不正确');
        }

        $validate = new PurchasePayPWD();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        // 更改支付密码
        $paypwd = trim((string) input('post.password'));
        try {
            Db::name('user')->where('id', $user['id'])->update([
                'paypwd' => md5($paypwd),
            ]);
            datamsg(200, '成功');
        } catch (\Exception $e) {
            datamsg(400, '失败');
        }
    }

    //创建充值订单
    public function order(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }
        $uid = Db::name('user')->where('shop_id',$shopId)->value('id');

        if (!input('post.total_price') || !in_array(input('post.type'),[1,2])){
            datamsg(400,'缺少参数');
        }
        $currency_amount = input('post.total_price');
        if($currency_amount<0){
            datamsg(400,'参数错误');
        }
        if ($currency_amount < 10000){
            datamsg(400,'线上充值最小金额为10000');
        }
        $currency_symbol = $this->currency;
        $total_price = $this->getMainCurrencyPrice($currency_amount,$this->currency);
        $type = input('post.type');
        $img = input('post.img');
        if ($type == 1 && !input('post.img')){
            datamsg(400,'请上传支付凭证');
        }

        $order_number = 'SC' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);

        $re = Db::name('user_recharge')->insert([
            'uid'=>$uid,
            'order_number'=>$order_number,
            'total_price'=>$total_price,
            'currency_symbol'=>$currency_symbol,
            'currency_amount'=>$currency_amount,
            'type'=>$type,
            'img'=>empty($img) ? '' : $img,
            'add_time'=>time(),
        ]);
        if ($re){
            datamsg(200,'成功',['order_number'=>$order_number]);
        }else{
            datamsg(400,'失败');
        }
    }

    public function online(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $uid = Db::name('user')->where('shop_id',$shopId)->value('id');

        if (!input('post.total_price') || !in_array(input('post.type'),[2])){
            datamsg(400,'缺少参数');
        }
        $currency_amount = input('post.total_price');
        if ($currency_amount < 10000){
            datamsg(400,'线上充值最小金额为10000');
        }
        $currency_symbol = $this->currency;
        $total_price = $this->getMainCurrencyPrice($currency_amount,$this->currency);
        $type = input('post.type');

        $order_number = 'SC' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
        $re = Db::name('user_recharge')->insert([
            'uid'=>$uid,
            'order_number'=>$order_number,
            'total_price'=>$total_price,
            'currency_symbol'=>$currency_symbol,
            'currency_amount'=>$currency_amount,
            'type'=>$type,
            'add_time'=>time(),
        ]);
        if ($re){
            //发起支付
            $payModel = new \app\common\controller\Pay();
            $res_pay = $payModel->createPay($order_number,$total_price,$uid, 'https://m.muamau.com/my?name=MyAccount');
            if ($res_pay['code'] == '000' && !empty($res_pay['checkoutUrl'])){
                Db::commit();
                datamsg(200,'成功',['order_number'=>$order_number,'pay_url'=>$res_pay['checkoutUrl']]);
            }else{
                Db::rollback();
                datamsg(400,'失败',$res_pay);
            }
        }else{
            datamsg(400,'失败');
        }
    }

    //充值记录
    public function recharge(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }
        $uid = Db::name('user')->where('shop_id',$shopId)->value('id');

        $size = input('param.size',10);
        $page = input('param.page',1);
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        if (!input('post.date')){
            datamsg(400,'缺少参数');
        }
        $date = input('post.date');//年月
        $start = strtotime($date . '-01 00:00:00');
        $end = strtotime($date . '-' . date('t',$start) . ' 23:59:59');

        $total = 0;
        $list = Db::name('user_recharge')
            ->field('id,order_number,total_price,type,examine,add_time,reason')
            ->where(function ($q) use ($uid,$start,$end){
                $q->where(['uid'=>$uid,'type'=>2,'status'=>1])->where('add_time','between',[$start,$end]);
            })
            ->whereOr(function ($q) use ($uid,$start,$end){
                $q->where(['uid'=>$uid,'type'=>1])->where('add_time','between',[$start,$end]);
            })
            ->order('add_time','desc')
            ->paginate(['page'=>$page,'list_rows'=>$size])
            ->each(function ($v) use (&$total){
                if ($v['type'] == 1 && $v['examine'] == 1){
                    $total += $v['total_price'];
                }
                if ($v['type'] == 2){
                    $total += $v['total_price'];
                }
                return $v;
            });

        datamsg(200,'成功',['total_price'=>$total,'list'=>$list]);
    }

    //余额记录
    public function balance(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }
        $uid = Db::name('user')->where('shop_id',$shopId)->value('id');

        if (!input('post.date')){
            datamsg(400,'缺少参数');
        }
        $date = input('post.date');//年月
        $start = strtotime($date . '-01 00:00:00');
        $end = strtotime($date . '-' . date('t',$start) . ' 23:59:59');
        $where['create_time'] = ['between',[$start,$end]];

        $filter = input('post.filter');
        if(!$filter || !in_array($filter, [1,2,3,4,5])){
            $filter = 1;
        }
        $where['uid'] = ['=',$uid];
        if ($filter > 1){
            switch ($filter){
                case 2:
                    $where['type'] = 1;
                    break;
                case 3:
                    $where['type'] = 7;
                    break;
                case 4:
                    $where['type'] = ['in','3,4'];
                    break;
                case 5:
                    $where['type'] = 5;
                    break;
            }
        }

        $size = input('param.size',10);
        $page = input('param.page',1);
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $list = Db::name('user_balance')
            ->field('id,amount,status,type,table,table_id,create_time')
            ->where($where)
            ->order('id desc')
            ->paginate(['page'=>$page,'list_rows'=>$size])
            ->each(function ($v){
                $v['goods_name'] = '';
                if ($v['table'] == 'order_purchase'){
                    $order_id = Db::name('order_purchase')->where('id',$v['table_id'])->value('order_id');
                    $v['goods_name'] = Db::name('order_goods')->where('order_id',$order_id)->value('goods_name');
                }
                if ($v['table'] == 'user_order'){
                    $goods = Db::name('user_order_goods')->where('order_id',$v['table_id'])->column('goods_name');
                    if (count($goods) > 1){
                        $v['goods_name'] = implode(',',$goods);
                    }else{
                        $v['goods_name'] = $goods[0];
                    }
                }
                unset($v['table'],$v['table_id']);
                return $v;
            });

        //收入
        $data['income'] = Db::name('user_balance')
            ->where(['uid'=>$uid,'status'=>1])
            ->where('create_time','between',[$start,$end])
            ->sum('amount');
        //支出
        $data['pay'] = Db::name('user_balance')
            ->where(['uid'=>$uid,'status'=>2])
            ->where('create_time','between',[$start,$end])
            ->sum('amount');

        // 金额格式化
        $data = array_merge($data, moneyFormatAmounts(
            array_intersect_key($data, array_flip(['income', 'pay']))
        ));

        datamsg(200,'成功',['count'=>$data,'list'=>$list]);
    }
}
