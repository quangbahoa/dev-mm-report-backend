<?php

namespace app\shopapi\controller;

use app\Service\ThApplyService;
use think\Db;

class ThApply extends Common{

    //售后订单列表
    public function get_list(){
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

        //订单类型
        if (!input('post.type') || !in_array(input('post.type'),[1,2])){
            datamsg(400,'参数错误');
        }
        $type = input('post.type');//1,常规售后订单;2,采购售后订单
        $supplier_id = $shopId;
        if ($type == 2){
            $supplier_id = 0;
        }

        $filter = input('post.filter');
        if(!$filter || !in_array($filter, [1,2,3,4])){
            $filter = 1;
        }
        $where = [];

        switch ($filter) {
            //处理中
            case 1:
                $where['a.apply_status'] = ['in', [0, 1, 2, 6]];
                $sort                    = ['a.apply_time' => 'desc', 'a.id' => 'desc'];
                break;
            //已拒绝
            case 2:
                $where = ['a.apply_status' => 3];
                $sort  = ['a.refuse_time' => 'desc', 'a.id' => 'desc'];
                break;
            //已撤销
            case 3:
                $where = ['a.apply_status' => 5];
                $sort  = ['a.che_time' => 'desc', 'a.id' => 'desc'];
                break;
            //已完成
            case 4:
                $where = ['a.apply_status' => 4];
                $sort  = ['a.com_time' => 'desc', 'a.id' => 'desc'];
                break;
        }

        //搜索
        if (input('post.search')) {
            $where['a.th_number|b.goods_name'] = ['like', '%'.input('post.search').'%'];
        }


        $data = Db::name('th_apply')->alias('a')
            ->join('order_goods b','a.orgoods_id = b.id')
            ->field('a.id,a.th_number,a.refund_price,a.apply_status,b.goods_name,b.thumb_url,b.goods_attr_str,b.price,b.goods_num,b.status')
            ->where(['a.shop_id'=>$shopId,'a.supplier_id'=>$supplier_id])
            ->where($where)
            ->order($sort??null)
            ->paginate($size);
        datamsg(200,'获取订单信息成功',$data);
    }

    //售后订单详情
    public function details(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if(!input('post.th_number')){
            datamsg(400,'缺少订单号',array('status'=>400));
        }
        $th_number = input('post.th_number');

        $info = Db::name('th_apply')->where(['shop_id'=>$shopId,'th_number'=>$th_number])->find();
        if(!$info){
            datamsg(400,'找不到相关订单',array('status'=>400));
        }

        $info['goods'] = Db::name('order_goods')
            ->where('id',$info['orgoods_id'])
            ->field('goods_id,goods_name,thumb_url,goods_attr_str,price,goods_num,th_status')
            ->find();

        //退货寄回显示单号
        if ($info['dcfh_status'] == 1){
            $tui_wuliu = Db::name('tui_wuliu')->where(['th_id'=>$info['id']])->field('ps_name,ps_num,logistics_id')->find();
            $info['return'] = $tui_wuliu;
        }

        datamsg(200,'获取订单详情成功',set_lang($info));
    }

    //售后订单申请同意
    public function agree(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $shop_shdz = Db::name('shop_shdz')->where(['shop_id'=>$shopId])->find();
        if ($shop_shdz == null){
            datamsg(400,'请先完成退货申请');
        }
        if(!input('post.th_number')){
            datamsg(400,'缺少订单号',array('status'=>400));
        }
        $th_number = input('post.th_number');

        $info = Db::name('th_apply')->alias('a')
            ->join('order b','b.id = a.order_id')
            ->field('a.*,b.zf_type')
            ->where(['a.th_number'=>$th_number,'a.shop_id'=>$shopId,'a.apply_status'=>0])
            ->find();
        if (empty($info)){
            datamsg(400,'找不到相关退换货申请信息',array('status'=>400));
        }

        //采购订单查看商家是否已付款
        if ($info['supplier_id'] == 0){
            $purchase = Db::name('order_purchase')->where(['shop_id'=>$shopId,'order_id'=>$info['order_id']])->find();
            if (!empty($purchase) && $purchase['state'] == 1){
                //商家已付款订单,交由平台处理
                Db::name('th_apply')->where('id',$info['id'])->update(['apply_status'=>6, 'is_to_admin' => 1]);
                datamsg(200,'成功',array('status'=>200));
            }
        }

        if ($info['status'] == 1){//仅退款
            if ($info['zf_type'] == 1){
                //余额支付直接退回余额
                $re = $this->balance($info);
                if ($re){
                    datamsg(200,'成功',array('status'=>200));
                }else{
                    datamsg(400,'失败',array('status'=>400));
                }
            }
        }elseif ($info['status'] == 2){//退货退款
            //退货售后订单用户最晚寄回时间
            $send_back_time = Db::name('order_timeout')->where('id',1)->value('send_back_time');
            if (empty($send_back_time)){
                $send_back_time = 7;
            }
            //更改常规售后订单状态
            Db::name('th_apply')->where('id',$info['id'])->update([
                'apply_status'=>2,
                'yhfh_timeout'=>time() + ($send_back_time * 86400),
                'is_to_admin' => 1
            ]);
            datamsg(200,'成功',array('status'=>200));
        }
    }

    //售后订单申请拒绝
    public function refuse(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if(!input('post.th_number')){
            datamsg(400,'缺少订单号',array('status'=>400));
        }
        $th_number = input('post.th_number');

        $info = Db::name('th_apply')
            ->where(['th_number'=>$th_number,'shop_id'=>$shopId,'apply_status'=>0])
            ->find();
        if (empty($info)){
            datamsg(400,'找不到相关退换货申请信息',array('status'=>400));
        }

        $refuse = '';
        if (input('post.reason')){
            $refuse = input('post.reason');
        }

        //更改售后订单状态
        Db::name('th_apply')
            ->where(['th_number'=>$th_number,'shop_id'=>$shopId,'apply_status'=>0])
            ->update(['apply_status'=>3,'refuse_time'=>time(),'refuse_reason'=>$refuse]);

        datamsg(200,'成功',array('status'=>200));
    }

    //余额退款
    public function balance($info){
        $time = time();
        $user_info = Db::name('member')->where('id',$info['user_id'])->find();
        // 启动事务
        Db::startTrans();
        try{
            //更改售后订单状态
            Db::name('th_apply')->where('id',$info['id'])->update([
                'apply_status'=>4,
                'agree_time'=>$time,
                'com_time'=>$time,
                'dakuan_status'=>1,
                'dakuan_time'=>$time
            ]);

            //更改商品订单状态
            Db::name('order_goods')->where('id',$info['orgoods_id'])->update(['th_status'=>4]);

            //增加用户余额
            Db::name('member')->where('id',$info['user_id'])->setInc('balance',$info['refund_price']);

            //添加用户余额变更记录
            Db::name('balance_record')->insert([
                'create_time'=>time(),
                'uid'=>$info['user_id'],
                'amount'=>$info['refund_price'],
                'old_balance'=>$user_info['balance'],
                'new_balance'=>$user_info['balance'] + $info['refund_price'],
                'status'=>1,
                'type'=>2,
                'table'=>'th_apply',
                'table_id'=>$info['id'],
            ]);

            // 提交事务
            Db::commit();
            return true;
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            return false;
        }
    }

    public function qrshouhuo()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $shop_id = $tokenRes['shop_id'];

        $th_id = input('post.th_id');
        if (!$th_id) {
            api_throw('缺少退换申请信息，操作失败');
        }

        $applys = Db::name('th_apply')
            ->where('id', $th_id)
            ->where('shop_id', $shop_id)
            ->where('status', 2)
//            ->where('apply_status', 2)
            ->where('dcfh_status', 1)
            ->where('sh_status', 0)
            ->find();

        if (!$applys || $applys['supplier_id'] == 0) {
            api_throw('退换申请信息错误，操作失败');
        }

        $ordouts = Db::name('order_timeout')->where('id', 1)->find();
        $count = 0;

        if ($applys['status'] == 2) {
            $shoptui_timeout = time() + $ordouts['shoptui_timeout'] * 24 * 3600;
            $count = Db::name('th_apply')->update([
                'apply_status'    => 1,
                'sh_status'       => 1,
                'sh_time'         => time(),
                'shoptui_timeout' => $shoptui_timeout,
                'id'              => $th_id,
            ]);
        } elseif ($applys['status'] == 3) {
            $count = Db::name('th_apply')->update([
                'sh_status' => 1,
                'sh_time'   => time(),
                'id'        => $th_id,
            ]);
        }

        if ($count > 0) {
            datamsg(200, '收货成功');
        } else {
            api_throw('收货失败');
        }
    }

    //商家拒绝退款
    public function sellerRefuse()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }
        $shop_id = $tokenRes['shop_id'];
        $reason  = input('post.reason');
        $th_id   = input('post.th_id');
        $time    = time();
        $apply   = Db::name('th_apply')->where(['id' => $th_id, 'shop_id' => $shop_id])->find();

        if ($reason == null) {
            api_throw('请输入拒绝原因');
        }
        if ($apply == null) {
            api_throw('缺少退换申请信息，操作失败');
        }
        if ($apply['supplier_id'] == 0 && $apply['apply_status'] == 1){
            api_throw('操作失败');
        }

        Db::startTrans();
        try {
            //更改退款订单状态
            Db::name('th_apply')->where('id', $th_id)->update([
                'apply_status'  => 3,
                'refuse_time'   => $time,
                'refuse_reason' => $reason,
                'refuse_image'  => input('post.refuse_image'),
            ]);
            //更改订单商品状态
            Db::name('order_goods')
                ->where('order_id', $apply['order_id'])
                ->update(['th_status' => 2]);
            // 提交事务
            Db::commit();
            api_return('操作成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            api_throw('操作失败');
        }
    }

    public function complete()
    {
        // 检查令牌
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        $shop_id = $tokenRes['shop_id'];
        $th_id = input('post.th_id');

        if (!$th_id) {
            datamsg(400, '缺少退换申请信息，操作失败');
        }

        // 查找申请信息
        $applys = ThApplyService::findApply($th_id, $shop_id);

        if (!$applys) {
            datamsg(400, '退换申请信息错误，操作失败');
        }

        // 查找超时设置和订单商品信息
        $ordouts = Db::name('order_timeout')->where('id', 1)->find();
        $orgoods = Db::name('order_goods')->where('id', $applys['orgoods_id'])->field('goods_id, goods_attr_id')->find();

        if (!$orgoods) {
            datamsg(400, '找不到相关退换商品');
        }

        // 启动事务
        Db::startTrans();
        try {
            // 更新退换申请状态
            ThApplyService::updateApplyStatus($th_id, $applys['orgoods_id'], $applys['order_id']);

            // 更新订单状态和商品状态
            ThApplyService::updateOrderStatus($applys, $ordouts);

            // 如果订单不是余额支付，处理用户钱包
            if (ThApplyService::isNonBalancePayment($applys['order_id'])) {
                ThApplyService::handleWalletRefund($applys, $th_id);
            }

            // 提交事务
            Db::commit();
            datamsg(200, '确认完成成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '操作失败');
        }
    }
}
