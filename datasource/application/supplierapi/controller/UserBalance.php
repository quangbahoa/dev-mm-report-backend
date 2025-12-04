<?php

namespace app\supplierapi\controller;

use think\Db;

class UserBalance extends Common{

    //收支记录
    public function lst(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $uid = $tokenRes['supplier_id'];

        $filter = input('post.filter');
        if(!$filter || !in_array($filter, [1,2,3])){
            $filter = 1;
        }
        $where['uid'] = ['=',$uid];
        if ($filter > 1){
            $where['status'] = ['=',$filter - 1];
        }

        $size = input('param.size',10);
        $page = input('param.page',1);
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $list = Db::name('user_balance')
            ->field('id,amount,status,type,table,table_id,create_time')
            ->where($where)
            ->order('create_time desc')
            ->paginate(['page'=>$page,'list_rows'=>$size])
            ->each(function ($v){
                $v['order_number'] = '';
                if ($v['table'] != 'admin'){
                    if($v['table'] == 'user_withdraw'){
                        $v['order_number'] = Db::name($v['table'])->where('id',$v['table_id'])->value('tx_number');
                    }elseif($v['table'] == 'order_after_sale'){
                        $v['order_number'] = Db::name($v['table'])->where('id',$v['table_id'])->value('as_order_no');
                    }elseif($v['table'] == 'th_apply'){
                        $v['order_number'] = Db::name($v['table'])->where('id',$v['table_id'])->value('th_number');
                    }elseif($v['table'] == 'stock_up_order'){
                        $v['order_number'] = Db::name($v['table'])->where('id',$v['table_id'])->value('order_no');
                    } else{
                        $v['order_number'] = Db::name($v['table'])->where('id',$v['table_id'])->value('order_number');
                    }
                }
                unset($v['table'],$v['table_id']);
                return $v;
            });

        datamsg(200,'成功',$list);
    }

    //充值记录
    public function recharge(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $uid = $tokenRes['supplier_id'];

        $size = input('param.size',10);
        $page = input('param.page',1);
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $list = Db::name('user_recharge')
            ->field('id,order_number,total_price,type,examine,add_time')
            ->where(['uid'=>$uid])
            ->order('add_time desc')
            ->paginate(['page'=>$page,'list_rows'=>$size]);

        datamsg(200,'成功',$list);
    }

    //充值详情
    public function detail(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.id')){
            datamsg(400,'缺少参数');
        }

        $info = Db::name('user_recharge')
            ->field('id,order_number,total_price,type,img,examine,reason,add_time')
            ->where(['id'=>input('post.id'),'uid'=>$uid])
            ->find();
        if (empty($info)){
            datamsg(400,'信息错误');
        }

        datamsg(200,'成功',$info);
    }

    //创建充值订单
    public function order(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.total_price') || !in_array(input('post.type'),[1,2])){
            datamsg(400,'缺少参数');
        }
        $currency_amount = input('post.total_price');
        $currency_symbol = $this->currency;
        $total_price = abs($currency_amount);
        $min_price = 10000;
        if ($total_price < $min_price){
            datamsg(400,lang('最小充值金额为').$min_price);
        }
        $type = input('post.type');
        $img = input('post.img');
        if ($type == 1 && !input('post.img')){
            datamsg(400,'请上传支付凭证');
        }

        $order_number = 'C' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);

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

    //线下充值收款账户
    public function bank(){
        $info = Db::name('admin_bankcard')->where('type',1)->find();
        unset($info['type']);
        datamsg(200,'成功',$info);
    }
}
