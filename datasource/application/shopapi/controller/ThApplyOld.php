<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;
use EasyWeChat\Factory;

class ThApply extends Common{

    public function getThApplyList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }

        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;

        $ordouts = Db::name('order_timeout')->where('id',1)->find();
        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3,4,5,10))){
            $filter = 10;
        }

        switch ($filter){
            //待平台审核
            case 1:
                $where = array('a.shop_id'=>$shopId,'a.apply_status'=>0);
                break;
            //平台已同意
            case 2:
                $where = array('a.shop_id'=>$shopId,'a.apply_status'=>1);
                break;
            //平台已拒绝
            case 3:
                $where = array('a.shop_id'=>$shopId,'a.apply_status'=>2);
                break;
            //已完成
            case 5:
                $where = array('a.shop_id'=>$shopId,'a.apply_status'=>3);
                break;
            //用户已撤销
            case 4:
                $where = array('a.shop_id'=>$shopId,'a.apply_status'=>4);
                break;
            //全部
            case 10:
                $where = array('a.shop_id'=>$shopId);
                break;
        }


        $orderes = Db::name('th_apply')
            ->alias('a')
            ->field('a.id,a.th_number,a.thfw_id,a.apply_status,a.tui_price,a.tui_num,a.orgoods_id,a.order_id,a.dcfh_status,a.sh_status,a.fh_status,a.shou_status,a.check_timeout,a.shoptui_timeout,a.yhfh_timeout,a.yhshou_timeout,a.shop_id,b.shop_name')
            ->join('sp_shops b','a.shop_id = b.id','INNER')
            ->where($where)
            ->order('a.apply_time desc')
            ->limit($offset,$perpage)
            ->select();
        if($orderes){
            foreach ($orderes as $k => $v){
                switch($v['thfw_id']){
                    case 1:
                        if($v['apply_status'] == 0){
                            $orderes[$k]['order_zt'] = '待商家处理';
                        }elseif($v['apply_status'] == 1){
                            $orderes[$k]['order_zt'] = '待商家退款';
                        }elseif($v['apply_status'] == 2){
                            $orderes[$k]['order_zt'] = '平台拒绝申请';
                        }elseif($v['apply_status'] == 3){
                            $orderes[$k]['order_zt'] = '退款已完成';
                        }elseif($v['apply_status'] == 4){
                            $orderes[$k]['order_zt'] = '已撤销';
                        }
                        break;
                    case 2:
                        if($v['apply_status'] == 0){
                            $orderes[$k]['order_zt'] = '待商家处理';
                        }elseif($v['apply_status'] == 1){
                            if($v['dcfh_status'] == 0){
                                $orderes[$k]['order_zt'] = '待用户发货';
                            }elseif($v['dcfh_status'] == 1 && $v['sh_status'] == 0){
                                $orderes[$k]['order_zt'] = '待商家收货';
                            }elseif($v['dcfh_status'] == 1 && $v['sh_status'] == 1){
                                $orderes[$k]['order_zt'] = '待商家退款';
                            }
                        }elseif($v['apply_status'] == 2){
                            $orderes[$k]['order_zt'] = '平台拒绝申请';
                        }elseif($v['apply_status'] == 3){
                            $orderes[$k]['order_zt'] = '退款已完成';
                        }elseif($v['apply_status'] == 4){
                            $orderes[$k]['order_zt'] = '已撤销';
                        }
                        break;
                    case 3:
                        if($v['apply_status'] == 0){
                            $orderes[$k]['order_zt'] = '待商家处理';
                        }elseif($v['apply_status'] == 1){
                            if($v['dcfh_status'] == 0){
                                $orderes[$k]['order_zt'] = '待用户发货';
                            }elseif($v['dcfh_status'] == 1 && $v['sh_status'] == 0){
                                $orderes[$k]['order_zt'] = '待商家收货';
                            }elseif($v['sh_status'] == 1 && $v['fh_status'] == 0){
                                $orderes[$k]['order_zt'] = '待商家发货';
                            }elseif($v['fh_status'] == 1 && $v['shou_status'] == 0){
                                $orderes[$k]['order_zt'] = '待用户收货';
                            }
                        }elseif($v['apply_status'] == 2){
                            $orderes[$k]['order_zt'] = '平台拒绝申请';
                        }elseif($v['apply_status'] == 3){
                            $orderes[$k]['order_zt'] = '换货已完成';
                        }elseif($v['apply_status'] == 4){
                            $orderes[$k]['order_zt'] = '已撤销';
                        }
                        break;
                }
                $orderes[$k]['orgoods'] = Db::name('order_goods')->where('id',$v['orgoods_id'])->where('order_id',$v['order_id'])->field('id,goods_id,goods_name,thumb_url,goods_attr_str,goods_num,th_status,order_id')->find();


                $orderes[$k]['orgoods']['thumb_url'] = url_format($orderes[$k]['orgoods']['thumb_url'],$webconfig['weburl']);

            }
        }

        datamsg(200, '获取售后订单列表信息成功',set_lang($orderes));
    }


    //退换申请详情
    public function getThApplyInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $thOrderId = input('post.id');
        if(!$thOrderId){
            datamsg(400,'缺少退换订单编号');
        }

        $applys = Db::name('th_apply')
            ->where('id',$thOrderId)
            ->field('id,th_number,thfw_id,sh_type,th_reason,th_content,tui_price,tui_num,contacts,telephone,shengshiqu,address,orgoods_id,order_id,apply_status,apply_time,agree_time,refuse_time,refuse_reason,dcfh_status,dcfh_time,sh_status,sh_time,fh_status,fh_time,shou_status,shou_time,che_time,com_time,check_timeout,shoptui_timeout,yhfh_timeout,yhshou_timeout,shop_id')
            ->find();
        if(!$applys){
            datamsg(400,'找不到相关退换货信息');
        }

        $webconfig = $this->webconfig;


        $orders = Db::name('order')
            ->where('id',$applys['order_id'])
            ->where('state',1)
            ->field('id,ordernumber,fh_status')
            ->find();
        if(!$orders){
            datamsg(400,'订单信息错误');
        }
        $orgoods = Db::name('order_goods')
            ->where('id',$applys['orgoods_id'])
            ->where('order_id',$orders['id'])
            ->where('th_status','neq',0)
            ->field('id,goods_id,goods_name,thumb_url,goods_attr_str,price,goods_num,order_id')
            ->find();
        if(!$orgoods){
            datamsg(400,'订单商品信息错误');
        }
        $orgoods['ordernumber'] = $orders['ordernumber'];
        $orgoods['fh_status'] = $orders['fh_status'];

        $orgoods['thumb_url'] = url_format($orgoods['thumb_url'],$webconfig['weburl']);
        $applys['apply_time'] = date('Y-m-d H:i:s',$applys['apply_time']);
        if(!empty($applys['agree_time'])){
            $applys['agree_time'] = date('Y-m-d H:i:s',$applys['agree_time']);
        }

        if(!empty($applys['refuse_time'])){
            $applys['refuse_time'] = date('Y-m-d H:i:s',$applys['refuse_time']);
        }

        if(!empty($applys['dcfh_time'])){
            $applys['dcfh_time'] = date('Y-m-d H:i:s',$applys['dcfh_time']);
        }

        if(!empty($applys['sh_time'])){
            $applys['sh_time'] = date('Y-m-d H:i:s',$applys['sh_time']);
        }

        if(!empty($applys['fh_time'])){
            $applys['fh_time'] = date('Y-m-d H:i:s',$applys['fh_time']);
        }

        if(!empty($applys['shou_time'])){
            $applys['shou_time'] = date('Y-m-d H:i:s',$applys['shou_time']);
        }

        if(!empty($applys['che_time'])){
            $applys['che_time'] = date('Y-m-d H:i:s',$applys['che_time']);
        }

        if(!empty($applys['com_time'])){
            $applys['com_time'] = date('Y-m-d H:i:s',$applys['com_time']);
        }

        $applys['thfw'] = Db::name('thcate')->where('id',$applys['thfw_id'])->value('cate_name');

        if($applys['apply_status'] == 0){
            $applys['zhuangtai'] = '待商家同意';
            $applys['filter'] = 1;
            $applys['sycheck_timeout'] = time2string($applys['check_timeout']-time());
        }elseif(in_array($applys['apply_status'], array(1,3))){
            switch ($applys['thfw_id']){
                case 1:
                    if($applys['apply_status'] == 1){
                        $applys['zhuangtai'] = '商家已同意（退款中）';
                        $applys['filter'] = 2;
                        $applys['syshoptui_timeout'] = time2string($applys['shoptui_timeout']-time());
                    }elseif($applys['apply_status'] == 3){
                        $applys['zhuangtai'] = '退款已完成';
                        $applys['filter'] = 3;
                    }
                    break;
                case 2:
                    if($applys['apply_status'] == 1){
                        if($applys['dcfh_status'] == 0){
                            $applys['zhuangtai'] = '商家已同意（填写退货物流信息）';
                            $applys['filter'] = 4;
                            $applys['syyhfh_timeout'] = time2string($applys['yhfh_timeout']-time());
                        }elseif($applys['dcfh_status'] == 1 && $applys['sh_status'] == 0){
                            $applys['zhuangtai'] = '等待商家确认收货（退货退款中）';
                            $applys['filter'] = 5;
                        }elseif($applys['dcfh_status'] == 1 && $applys['sh_status'] == 1){
                            $applys['zhuangtai'] = '商家已收货（退货退款中）';
                            $applys['filter'] = 6;
                            $applys['syshoptui_timeout'] = time2string($applys['shoptui_timeout']-time());
                        }
                    }elseif($applys['apply_status'] == 3){
                        $applys['zhuangtai'] = '退货退款已完成';
                        $applys['filter'] = 7;
                    }
                    break;
                case 3:
                    if($applys['apply_status'] == 1){
                        if($applys['dcfh_status'] == 0){
                            $applys['zhuangtai'] = '商家已同意（填写退货物流信息）';
                            $applys['filter'] = 8;
                            $applys['syyhfh_timeout'] = time2string($applys['yhfh_timeout']-time());
                        }elseif($applys['dcfh_status'] == 1 && $applys['sh_status'] == 0){
                            $applys['zhuangtai'] = '等待商家确认收货（换货中）';
                            $applys['filter'] = 9;
                        }elseif($applys['dcfh_status'] == 1 && $applys['sh_status'] == 1 && $applys['fh_status'] == 0){
                            $applys['zhuangtai'] = '商家已收货（换货中）';
                            $applys['filter'] = 10;
                        }elseif($applys['dcfh_status'] == 1 && $applys['sh_status'] == 1 && $applys['fh_status'] == 1){
                            $applys['zhuangtai'] = '商家已发货（换货中）';
                            $applys['filter'] = 11;
                            $applys['syyhshou_timeout'] = time2string($applys['yhshou_timeout']-time());
                        }
                    }elseif($applys['apply_status'] == 3){
                        $applys['zhuangtai'] = '换货已完成';
                        $applys['filter'] = 12;
                    }
                    break;
            }
        }elseif($applys['apply_status'] == 2){
            $applys['zhuangtai'] = '商家已拒绝';
            $applys['filter'] = 13;
        }elseif($applys['apply_status'] == 4){
            $applys['zhuangtai'] = '已撤销';
            $applys['filter'] = 14;
        }

        $thpicres = Db::name('thapply_pic')->where('th_id',$applys['id'])->select();

        if(in_array($applys['thfw_id'],array(2,3)) && $applys['apply_status'] == 1){
            $shopdzs = Db::name('shop_shdz')->where('shop_id',$applys['shop_id'])->find();
        }else{
            $shopdzs = array();
        }

        $tuiwulius = array();
        if(in_array($applys['thfw_id'], array(2,3)) && $applys['apply_status'] == 1 && $applys['dcfh_status'] == 1){
            $tuiwulius = Db::name('tui_wuliu')->where('th_id',$applys['id'])->find();
        }
        $wulius = array();
        if($applys['thfw_id'] == 3 && $applys['dcfh_status'] == 1 && $applys['sh_status'] == 1 ){
            $wulius = Db::name('huan_wuliu')->alias('a')->field('a.*,b.log_name,b.telephone')->join('sp_logistics b','a.ps_id = b.id','LEFT')->where('a.th_id',$applys['id'])->find();
            if(empty($wulius)){
                $wulius['psnum']="";
                $wulius['id']="";
            }
        }

        $thapplyinfo = array('orgoods'=>$orgoods,'applys'=>$applys,'thpicres'=>$thpicres,'shopdzs'=>$shopdzs,'tuiwulius'=>$tuiwulius,'wulius'=>$wulius);
        datamsg(200,'获取退换货申请信息成功',set_lang($thapplyinfo));

    }
    
    //商家审核退换申请
    public function checkedThApply(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $data = input('post.');

        if(!$data['id']){
            datamsg(400, '缺少退换申请信息，操作失败');
        }

        if(!$data['apply_status'] && !in_array($data['apply_status'], array(1,2))){
            datamsg(400, '请选择同意或拒绝');
        }

        $applys = Db::name('th_apply')->where('id',$data['id'])->where('shop_id',$shopId)->where('apply_status',0)->find();
        if(!$applys){
            datamsg(400, '退换申请信息错误，操作失败');
        }
        $ordouts = Db::name('order_timeout')->where('id',1)->find();

        if($applys['thfw_id'] == 1){
            $orders = Db::name('order')->where('id',$applys['order_id'])->where('state',1)->field('id,fh_status')->find();
            if($orders['fh_status'] == 0 && $data['apply_status'] == 2){
                datamsg(400, '未发货订单不允许拒绝仅退款申请');
            }
        }

        switch ($data['apply_status']){
            case 1:
                // 启动事务
                Db::startTrans();
                try{
                    if($applys['thfw_id'] == 1){
                        $shoptui_timeout = time()+$ordouts['shoptui_timeout']*24*3600;
                        Db::name('th_apply')->update(array('apply_status'=>$data['apply_status'],'agree_time'=>time(),'shoptui_timeout'=>$shoptui_timeout,'id'=>$data['id']));
                    }elseif(in_array($applys['thfw_id'], array(2,3))){
                        $yhfh_timeout = time()+$ordouts['yhfh_timeout']*24*3600;
                        Db::name('th_apply')->update(array('apply_status'=>$data['apply_status'],'agree_time'=>time(),'yhfh_timeout'=>$yhfh_timeout,'id'=>$data['id']));
                    }

                    if(in_array($applys['thfw_id'], array(1,2))){
                        $th_status = 2;
                    }elseif($applys['thfw_id'] == 3){
                        $th_status = 6;
                    }

                    if(!empty($th_status)){
                        Db::name('order_goods')->update(array('th_status'=>$th_status,'id'=>$applys['orgoods_id']));
                    }
                    // 提交事务
                    Db::commit();
                    datamsg(200, '操作成功');
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    datamsg(400, '操作失败');
                }
                break;
            case 2:
                if(!empty($data['refuse_reason'])){
                    datamsg(400, '请填写拒绝原因');
                }

                // 启动事务
                Db::startTrans();
                try{
                    $count = Db::name('th_apply')->update(array('apply_status'=>$data['apply_status'],'refuse_reason'=>$data['refuse_reason'],'refuse_time'=>time(),'id'=>$data['id']));
                    if(in_array($applys['thfw_id'], array(1,2))){
                        $th_status = 3;
                    }elseif($applys['thfw_id'] == 3){
                        $th_status = 7;
                    }
                    if(!empty($th_status)){
                        Db::name('order_goods')->update(array('th_status'=>$th_status,'id'=>$applys['orgoods_id']));
                    }
                    // 提交事务
                    Db::commit();
                    datamsg(200, '操作成功');
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    datamsg(400, '操作失败');
                }
                break;
        }

    }
    
    //商家确认收货
    public function shopConfirmReceipt(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $data = input('post.');
        if(!$data['id']){
            datamsg(400, '缺少退换申请信息，操作失败');
        }

        $applys = Db::name('th_apply')->where('id',$data['id'])->where('shop_id',$shopId)->where('thfw_id','in','2,3')->where('apply_status',1)->where('dcfh_status',1)->where('sh_status',0)->find();
        if(!$applys){
            datamsg(400, '退换申请信息错误，操作失败');
        }
        $ordouts = Db::name('order_timeout')->where('id',1)->find();

        // 启动事务
        Db::startTrans();
        try{
            if($applys['thfw_id'] == 2){
                $shoptui_timeout = time()+$ordouts['shoptui_timeout']*24*3600;
                $count = Db::name('th_apply')->update(array('sh_status'=>1,'sh_time'=>time(),'shoptui_timeout'=>$shoptui_timeout,'id'=>$data['id']));
            }elseif($applys['thfw_id'] == 3){
                $count = Db::name('th_apply')->update(array('sh_status'=>1,'sh_time'=>time(),'id'=>$data['id']));
            }
            // 提交事务
            Db::commit();
            datamsg(200, '收货成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '收货失败');
        }
    }
    
    //商家完成退换申请
    public function completeThApply(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }


        if(!input('post.th_id')) {
            datamsg(400, '缺少退换申请信息，操作失败');
        }
        $th_id = input('post.th_id');
        $applys = Db::name('th_apply')->where(function ($query) use ($th_id,$shopId){
            $query->where('id',$th_id)->where('shop_id',$shopId)->where('thfw_id',1)->where('apply_status',1)->where('shoptui_timeout','gt',time());
        })->whereOr(function ($query) use ($th_id,$shopId){
            $query->where('id',$th_id)->where('shop_id',$shopId)->where('thfw_id',2)->where('apply_status',1)->where('dcfh_status',1)->where('sh_status',1)->where('shoptui_timeout','gt',time());
        })->find();

        if(!$applys) {
            datamsg(400, '退换申请信息错误，操作失败');
        }

        $ordouts = Db::name('order_timeout')->where('id',1)->find();

        $orgoods = Db::name('order_goods')->where('id',$applys['orgoods_id'])->field('goods_id,goods_attr_id,hd_type,hd_id')->find();
        if(!$orgoods){
            datamsg(400, '找不到相关退换商品');
        }
        // 启动事务
        Db::startTrans();
        try{
            Db::name('th_apply')->update(array('apply_status'=>3,'com_time'=>time(),'id'=>$th_id));
            Db::name('order_goods')->update(array('th_status'=>4,'id'=>$applys['orgoods_id']));
            $ordergoods = Db::name('order_goods')->where('id','neq',$applys['orgoods_id'])->where('order_id',$applys['order_id'])->where('th_status','in','0,1,2,3,5,6,7,8')->field('id,th_status,integral,hd_type')->find();
            $orders = Db::name('order')->where('id',$applys['order_id'])->find();
            if(!$ordergoods){
                if($orders){
                    Db::name('order')->where('id',$applys['order_id'])->update(array('order_status'=>2,'shouhou'=>0,'can_time'=>time()));
                    if($orders['coupon_id']){
                        Db::name('member_coupon')->where('user_id',$orders['user_id'])->where('coupon_id',$orders['coupon_id'])->where('is_sy',1)->where('shop_id',$orders['shop_id'])->update(array('is_sy'=>0));
                    }
                }
            }else{
                $ordergoodres = Db::name('order_goods')->where('id','neq',$applys['orgoods_id'])->where('order_id',$applys['order_id'])->where('th_status','in','1,2,3,5,6,7')->field('id')->find();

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

            if(in_array($orgoods['hd_type'],array(0,3))){
                Db::name('product')->where('goods_id',$orgoods['goods_id'])->where('goods_attr',$orgoods['goods_attr_id'])->setInc('goods_number', $applys['tui_num']);
            }elseif($orgoods['hd_type'] == 1){
                Db::name('seckill')->where('id',$orgoods['hd_id'])->setInc('stock',$applys['tui_num']);
                Db::name('seckill')->where('id',$orgoods['hd_id'])->setDec('sold',$applys['tui_num']);
            }elseif($orgoods['hd_type'] == 2){
                Db::name('integral_shop')->where('id',$orgoods['hd_id'])->setInc('stock',$applys['tui_num']);
                Db::name('integral_shop')->where('id',$orgoods['hd_id'])->setDec('sold',$applys['tui_num']);
            }

            $orderZong = db('order_zong')->where(['id'=>$orders['zong_id']])->find();
            //支付宝支付
            if($orders['zf_type'] == 1){
                $alipayRes=db('alipay_config')->where('id',1)->find();

                $base_route = APP_PATH.'api'.'/libs/alipay/aop/';
                include($base_route.'AopClient.php');
                include($base_route.'/request/AlipayTradeRefundRequest.php');
                $aop = new \AopClient ();
                $aop->gatewayUrl = 'https://openapi.alipay.com/gateway.do';
                $aop->appId = $alipayRes['appid'];
                $aop->rsaPrivateKey = $alipayRes['private_key'];
                $aop->alipayrsaPublicKey = $alipayRes['public_key'];
                $aop->apiVersion = '1.0';
                $aop->signType = 'RSA2';
                $aop->postCharset='UTF-8';
                $aop->format='json';
                $object = new \stdClass();
                $object->out_trade_no = $orderZong['order_number'];
                $object->refund_amount = $applys['tui_price'];
                $object->out_request_no = $applys['th_number'];
                $object->refund_reason = '取消订单退款';


                $json = json_encode($object);
                $request = new \AlipayTradeRefundRequest();
                $request->setBizContent($json);

                $result = $aop->execute ( $request);

                $responseNode = str_replace(".", "_", $request->getApiMethodName()) . "_response";
                $resultCode = $result->$responseNode->code;
                if(empty($resultCode)&&$resultCode != 10000){
                    $value = array('status'=>0,'mess'=>'取消订单退款失败');
                    return json($value);
                }
            }

            //微信支付
            if($orders['zf_type'] == 2){

                $wechatePay = Factory::payment($this->wechatPayConfig);
                $result = $wechatePay->refund->byOutTradeNumber($orderZong['order_number'], $applys['th_number'], $orderZong['total_price']*100, $applys['tui_price']*100,['refund_desc' => '订单退款']);
                if($result['result_code'] !='SUCCESS'){
                    $value = array('status'=>0,'mess'=>lang('打款失败'));
                    return json($value);
                }
            }

            //余额支付
            if($orders['zf_type'] == 3){
                //处理用户钱包及明细
                $watId = Db::name('wallet')->where('user_id',$applys['user_id'])->value('id');
                $detailData = [];
                $detailData['de_type']     =    1;
                $detailData['sr_type']     =    2;
                $detailData['price']       =    $applys['tui_price'];
                $detailData['order_id']    =    $applys['order_id'];
                $detailData['order_type']  =    4;
                $detailData['user_id']     =    $applys['user_id'];
                $detailData['wat_id']      =    $watId;
                $detailData['time']        =    time();

                Db::name('detail')->insert($detailData);
                Db::name('wallet')->where('user_id',$applys['user_id'])->setInc('price', $detailData['price']);

                //处理商户钱包及明细
                $orderInfo = Db::name("order")->where("id",$applys['order_id'])->find();
                $shopWatId = Db::name('shop_wallet')->where('shop_id',$applys['shop_id'])->value('id');
                $shop_tui_price = isset($orderInfo) && !empty($orderInfo['shop_price']) ? $orderInfo['shop_price'] : $applys['tui_price'];
                $shopDetailData = [];
                $shopDetailData['de_type']     =    1;
                $shopDetailData['sr_type']     =    3;
                $shopDetailData['price']       =    $shop_tui_price;
                $shopDetailData['order_type']  =    4;
                $shopDetailData['order_id']    =    $applys['order_id'];
                $shopDetailData['shop_id']     =    $applys['shop_id'];
                $shopDetailData['wat_id']      =    $shopWatId;
                $shopDetailData['time']        =    time();

                Db::name('shop_detail')->insert($shopDetailData);
                Db::name('shop_wallet')->where('shop_id',$applys['shop_id'])->setInc('price', $shop_tui_price);
            }
            //处理积分商品退还积分
            if($ordergoods['hd_type'] == 2){
                Db::name('member')->where('id',$applys['user_id'])->setInc('integral',$ordergoods['integral']);
                $data = [];
                $data['user_id'] = $orders['user_id'];
                $data['integral'] = $ordergoods['integral'];
                $data['type'] = 13;
                $data['order_id'] = $orders['id'];
                $data['class'] = 1;
                $data['addtime'] = time();
                Db::name('member_integral')->insert($data);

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
    
    //保存物流信息
    public function savewuliuThApply(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $data = input('post.');

        if(!$data['id']){
            datamsg(400, '退换货参数错误');
        }
        if(!$data['psnum']){
            datamsg(400, '运单号不能为空');
        }
        if(!$data['ps_id']){
            datamsg(400, '物流公司参数错误');
        }

        $wuliu_infos = Db::name('huan_wuliu')->where('psnum',$data['psnum'])->find();
        if($wuliu_infos){
            datamsg(400, '运单号已存在');
        }

        $logs = Db::name('logistics')->where('id',$data['ps_id'])->find();
        if(!$logs){
            datamsg(400, '物流信息错误，保存失败');
        }
        $applys = Db::name('th_apply')->where('id',$data['id'])->where('shop_id',$shopId)->where('thfw_id',3)->where('apply_status',1)->where('dcfh_status',1)->where('sh_status',1)->field('id')->find();
        if(!$applys){
            datamsg(400, '退换申请信息错误，保存失败');
        }

        $wulius = Db::name('huan_wuliu')->where('th_id',$data['id'])->find();
        if($wulius){
            // 启动事务
            Db::startTrans();
            try{
                $count = Db::name('huan_wuliu')->update(array('ps_id'=>$data['ps_id'],'psnum'=>$data['psnum'],'id'=>$wulius['id']));
                // 提交事务
                Db::commit();
                datamsg(200, '保存成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(400, '保存失败');
            }
        }else{
            // 启动事务
            Db::startTrans();
            try{
                $lastId = Db::name('huan_wuliu')->insertGetId(array('ps_id'=>$data['ps_id'],'psnum'=>$data['psnum'],'th_id'=>$data['id']));
                // 提交事务
                Db::commit();
                datamsg(200, '保存成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(400, '保存失败');
            }
        }

    }
    
    public function fachuThApply(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $data = input('post.');
        if(!$data['id']){
            datamsg(400, '缺少订单信息，发货失败');
        }

        $applys = Db::name('th_apply')->where('id',$data['id'])->where('shop_id',$shopId)->where('thfw_id',3)->where('apply_status',1)->where('dcfh_status',1)->where('sh_status',1)->where('fh_status',0)->field('id')->find();

        if(!$applys){
            datamsg(400, '找不到相关退换申请，发货失败');
        }
        $ordouts = Db::name('order_timeout')->where('id',1)->find();

        $wulius = Db::name('huan_wuliu')->where('th_id',$data['id'])->find();
        if(!$wulius){
            datamsg(400, '请先保存物流信息，发货失败');
        }
        // 启动事务
        Db::startTrans();
        try{
            $yhshou_timeout  = time()+$ordouts['yhshou_timeout']*24*3600;
            $count = Db::name('th_apply')->update(array('fh_status'=>1,'fh_time'=>time(),'yhshou_timeout'=>$yhshou_timeout,'id'=>$data['id']));
            // 提交事务
            Db::commit();
            datamsg(200, '发货成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '发货失败');
        }
    }
    
    public function search(){
        $shopId = session('shopsh_id');
        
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
        $where['a.shop_id'] = $shopId;
        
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
