<?php

namespace app\supplierapi\controller;

use app\Service\OrderService;
use think\Db;

class UserOrder extends Common{

    //我的订单列表
    public function lst(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $uid = $tokenRes['supplier_id'];
        $userData = Db::name('user')->where(['id'=>$uid])->find();
        $filter = input('post.filter');
        if(!$filter || !in_array($filter, [1,2,3])){
            $filter = 1;
        }
        $where['uid'] = ['=',$uid];
        $where2['shop_id'] = ['=',$userData['shop_id']];
        //只显示采购订单，不显示自营订单
        $where2['supplier_id'] = ['=',0];
        if ($filter > 1){
            $where['status'] = ['=',$filter - 2];
            $where2['state'] = ['=',$filter - 2];
        }

        $size = input('param.size',10);
        $page = input('param.page',1);
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

//        $list = Db::name('user_order')
//            ->field('id,order_number,total_price,status,time_out')
//            ->where($where)
//            ->order('id','desc')
//            ->paginate(['page'=>$page,'list_rows'=>$size])
//            ->each(function ($v){
//                $v['goods'] = Db::name('user_order_goods')
//                    ->field('goods_id,goods_name,thumb_url,goods_attr_str,price,goods_num,freight,tax_price,total_price')
//                    ->where('order_id',$v['id'])
//                    ->select();
//                return $v;
//            });

        $table1 = Db::name('user_order')
            ->field('id,order_number,total_price,status,time_out, 1 as type,freight,tax_price,total_price,addtime')
            ->where($where)
            ->order('id','desc')
            ->buildSql();
        $table2 = Db::name('order')
            ->field('id,ordernumber as order_number,total_price,state as status,time_out, 2 as type,freight,tax_price,total_price,addtime')
            ->where($where2)
            ->order('id','desc')
            ->union($table1)
            ->buildSql();
        $orderService=new OrderService();
        $list = Db::table($table2.' as f')
            ->order('f.addtime desc')
            ->paginate(['page'=>$page,'list_rows'=>$size])
            ->each(function ($v)use ($orderService){
                if($v['type'] == 1){
                    $v['goods'] = Db::name('user_order_goods')
                        ->field('goods_id,goods_name,thumb_url,goods_attr_str,price,goods_num,freight,tax_price,total_price')
                        ->where('order_id',$v['id'])
                        ->select();
                }else{
                    $order = Db::name('order')->where(['id'=>$v['id']])->find();
                    if($order['fh_status'] == 1){
                        $v['status'] = 2;
                    }
                    if($order['order_status'] == 1){
                        $v['status'] = 3;
                    }
                    $v['goods'] = Db::name('order_goods')
                        ->field("goods_id,goods_name,thumb_url,goods_attr_str,goods_attr_id,price,goods_num,{$v['freight']} as freight,{$v['tax_price']} as tax_price,{$v['total_price']} as total_price")
                        ->where('order_id',$v['id'])
                        ->select();
                    $v['goods']=$orderService->thumbUrlRow($v['goods']);
                }
                $v['time'] = date('Y-m-d H:i:s',$v['addtime']);
                return $v;
            });
        datamsg(200,'成功',$list);
    }

    //订单详情
    public function detail(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.id')||!input('post.type')){
            datamsg(400,'缺少参数');
        }
        if(input('post.type')==1){
            $info = Db::name('user_order')->alias('a')
                ->join('sp_user_order_wuliu b','a.id = b.order_id','left')
                ->field('a.*,b.ps_name,b.ps_num')
                ->where(['a.id'=>input('post.id'),'a.uid'=>$uid])
                ->find();
            $info['goods'] = Db::name('user_order_goods')
                ->field('goods_id,goods_name,thumb_url,goods_attr_str,price,goods_num')
                ->where('order_id',$info['id'])
                ->select();
            $info['expressList'] = [];
            if($info['ps_num']){
                // $res = https_request('https://yyunion.bbcubest.com/Common/Upload/getExpressList',['ps_name'=>$info['ps_name'],'ps_num'=>$info['ps_num']]);
                // $res = json_decode($res,true);
                // if($res['status']==200){
                //     $info['expressList'] = $res['data'];
                // }
                $logistics = Db::name('logistics')->where(['log_name'=>$info['ps_name']])->find();
                $phone = substr($info['telephone'], -4);
                $info['expressList'] = getExpressList($info['ps_num'],$logistics['kdniao_code'],$phone);
            }
        }else{
            $info = Db::name('order')
                ->field('id,ordernumber as order_number,goods_price,freight,tax_price,total_price,state as status,time_out,addtime,
            contacts,telephone,country,province,city,area,address,fh_status,order_status')
                ->where(['id'=>input('post.id')])
                ->find();
            if($info['fh_status'] == 1){
                $info['status'] = 2;
            }
            if($info['order_status'] == 1){
                $info['status'] = 3;
            }
            $info['goods'] = Db::name('order_goods')
                ->field('goods_id,goods_name,thumb_url,goods_attr_str,price,goods_num')
                ->where('order_id',$info['id'])
                ->select();
        }

        if (empty($info)){
            datamsg(400,'信息错误');
        }

        datamsg(200,'成功',$info);
    }

    //确认收货
    public function confirm(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.id')){
            datamsg(400,'缺少参数');
        }

        $info = Db::name('user_order')
            ->where(['id'=>input('post.id'),'uid'=>$uid,'status'=>2])
            ->find();
        if (empty($info)){
            datamsg(400,'信息错误');
        }
        //更改订单状态
        $re = Db::name('user_order')
            ->where('id',$info['id'])
            ->update(['status'=>3,'coll_time'=>time()]);
        if ($re){
            datamsg(200,'成功');
        }else{
            datamsg(400,'失败');
        }
    }

    //取消订单
    public function cancel(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $uid = $tokenRes['supplier_id'];

        if (!input('post.id')){
            datamsg(400,'缺少参数');
        }

        $info = Db::name('user_order')
            ->where(['id'=>input('post.id'),'uid'=>$uid])
            ->where('status','in',[0,1])
            ->find();
        if (empty($info)){
            datamsg(400,'信息错误');
        }
        $goods = Db::name('user_order_goods')->where('order_id',$info['id'])->select();
        if (empty($goods)){
            datamsg(400,'找不到订单商品');
        }

        // 启动事务
        Db::startTrans();
        try{
            //更改订单状态
            Db::name('user_order')
                ->where(['id'=>input('post.id'),'uid'=>$uid])
                ->update(['status'=>4,'can_time'=>time()]);

            foreach ($goods as $v){
                //退回库存
                if (empty($v['goods_attr_id'])){
                    Db::name('goods')->where('id',$v['goods_id'])->setInc('total',$v['goods_num']);
                }else{
                    Db::name('goods_option')->where('specs',$v['goods_attr_id'])->setInc('stock',$v['goods_num']);
                }
            }

            if($info['status']==1){
                $user_info = Db::name('user')->where('id',$uid)->find();
                //添加用户余额变更记录
                Db::name('user_balance')->insert([
                    'uid'=>$uid,
                    'amount'=>$info['total_price'],
                    'old_balance'=>$user_info['balance'],
                    'new_balance'=>$user_info['balance'] + $info['total_price'],
                    'status'=>1,
                    'type'=>2,
                    'table'=>'user_order',
                    'table_id'=>$info['id'],
                    'create_time'=>time(),
                ]);
                //增加用户余额
                Db::name('user')->where('id',$uid)->setInc('balance',$info['total_price']);
            }

            // 提交事务
            Db::commit();
            datamsg(200,'成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400,'失败',$e->getMessage());
        }
    }
}
