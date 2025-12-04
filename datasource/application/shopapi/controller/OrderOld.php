<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;

class Order extends Common{
    //获取订单列表
    public function getOrderList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(empty($shopId) || $shopId == 0){
            datamsg(400,'缺少商家id参数');
        }
        if(!input('post.page') && !preg_match("/^\\+?[1-9][0-9]*$/", input('post.page'))){
            datamsg(400,'缺少页数参数',array('status'=>400));
        }

        $ordouts = Db::name('order_timeout')->where('id',1)->find();
        $webconfig = $this->webconfig;
        $perpage = 20;
        $offset = (input('post.page')-1)*$perpage;

        $filter = input('post.filter');
        if(!$filter || !in_array($filter, array(1,2,3,4,5,6,7))){
            $filter = 6;
        }

        switch($filter){
            //待付款
            case 1:
                $where = array('a.shop_id'=>$shopId,'a.state'=>0,'a.fh_status'=>0,'a.order_status'=>0,'a.is_show'=>1);
                $sort = array('a.addtime'=>'desc','a.id'=>'desc');
                break;
            //待发货
            case 2:
                $where = array('a.shop_id'=>$shopId,'a.state'=>1,'a.fh_status'=>0,'a.order_status'=>0,'a.is_show'=>1);
                $sort = array('a.pay_time'=>'desc','a.id'=>'desc');
                break;
            //待收货
            case 3:
                $where = array('a.shop_id'=>$shopId,'a.state'=>1,'a.fh_status'=>1,'a.order_status'=>0,'a.is_show'=>1);
                $sort = array('a.fh_time'=>'desc','a.id'=>'desc');
                break;
            //待评价
            case 4:
                $where = array('a.shop_id'=>$shopId,'a.state'=>1,'a.fh_status'=>1,'a.order_status'=>1,'a.ping'=>0,'a.is_show'=>1,'a.shouhou'=>0);
                $sort = array('a.coll_time'=>'desc','a.id'=>'desc');
                break;
            //已取消
            case 7:
                $where = array('a.shop_id'=>$shopId,'a.order_status'=>3,'a.is_show'=>1,'a.shouhou'=>0);
                $sort = array('a.coll_time'=>'desc','a.id'=>'desc');
                break;
            //全部
            case 6:
                $where = array('a.shop_id'=>$shopId,'a.is_show'=>1);
                $sort = array('a.addtime'=>'desc','a.id'=>'desc');
                break;
        }
        //判断无货源模式
        $openSourceGoods = get_config_value('open_source_goods');
        if(in_array($filter,array(1,2,3,4,6,7))){
            $orderes = Db::name('order')
                ->alias('a')
                ->field('a.id,a.ordernumber,a.coupon_id,a.total_price,a.integral,a.zf_type,a.state,a.fh_status,a.order_status,a.shouhou,a.ping,a.is_show,a.ping,a.order_type,a.pin_type,a.pin_id,a.shop_id,a.zdsh_time,a.time_out,a.coll_time,a.user_id,a.user_dakuan_status,a.source_type,b.shop_name')
                ->join('sp_shops b','a.shop_id = b.id','INNER')
                ->where($where)
                ->order($sort)
                ->limit($offset,$perpage)
                ->select();
            if($orderes){
                foreach ($orderes as $k => $v){
                    if($v['state'] == 0 && $v['fh_status'] == 0 && $v['order_status'] == 0 && $v['is_show'] == 1){
                        $orderes[$k]['order_zt'] = "待付款";
                        $orderes[$k]['filter'] = 1;
                    }elseif($v['state'] == 0 && $v['fh_status'] == 0 && $v['order_status'] == 2 && $v['is_show'] == 1){
                        $orderes[$k]['order_zt'] = "已关闭";
                        $orderes[$k]['filter'] = 5;
                    }elseif($v['state'] == 1 && $v['fh_status'] == 0 && $v['order_status'] == 0 && $v['is_show'] == 1){

                        if($openSourceGoods == 0){
                            $orderes[$k]['order_zt'] = "待发货";
                        }else{
                            if($v['source_type'] == 1){
                                $orderes[$k]['order_zt'] = "待申请发货";
                            }elseif($v['source_type'] == 2){
                                $orderes[$k]['order_zt'] = "待平台发货";
                            }
                        }

                        $orderes[$k]['filter'] = 2;
                    }elseif($v['state'] == 1 && $v['fh_status'] == 1 && $v['order_status'] == 0 && $v['is_show'] == 1){
                        $orderes[$k]['order_zt'] = "待收货";
                        $orderes[$k]['filter'] = 3;
                    }elseif($v['state'] == 1 && $v['fh_status'] == 1 && $v['order_status'] == 1 && $v['is_show'] == 1){
                        $orderes[$k]['order_zt'] = "已完成";
                        $orderes[$k]['filter'] = 4;
                    }elseif($v['order_status'] == 2 && $v['state'] ==1 && $v['is_show'] == 1){
                        $orderes[$k]['order_zt'] = "已关闭";
                        $orderes[$k]['filter'] = 5;
                    }elseif($v['order_status'] == 3 && $v['is_show'] == 1){
                        $orderes[$k]['order_zt'] = "已取消";
                        $orderes[$k]['filter'] = 6;
                    }

                    $orderes[$k]['goodsinfo'] = Db::name('order_goods')->where('order_id',$v['id'])->field('id,goods_id,goods_name,thumb_url,goods_attr_str,price,integral,hd_type,goods_num,th_status,order_id')->select();

                    $domain = $webconfig['weburl'];

                    foreach ($orderes[$k]['goodsinfo'] as $key => $val){
                        $orderes[$k]['goodsinfo'][$key]['thumb_url'] = url_format($val['thumb_url'],$webconfig['weburl']);
                        $hasComment = Db::name('comment')->where('goods_id',$val['goods_id'])->where('order_id',$val['order_id'])->find();
                        if($hasComment){
                            $orderes[$k]['goodsinfo'][$key]['hasComment'] = 1;
                        }else{
                            $orderes[$k]['goodsinfo'][$key]['hasComment'] = 0;
                        }
                        unset($hasComment);
                    }
                    $orderes[$k]['spnum'] = Db::name('order_goods')->where('order_id',$v['id'])->sum('goods_num');
                    $orderes[$k]['open_source_goods'] = $openSourceGoods;

                    $zong_order_number = Db::name('order_zong')->where("id",$v['zong_id'])->value("order_number");
                    //usdt支付截图
                    $orderes[$k]['usdt_img'] = db("order_usdt")->where('order_number',$zong_order_number)->find();
                    //银行卡支付
                    $orderes[$k]['order_card'] = db('order_card')->where('order_number',$zong_order_number)->find();
                }
            }
        }else{

            $orderes = Db::name('th_apply')
                ->alias('a')
                ->field('a.id,a.th_number,a.thfw_id,a.apply_status,a.tui_price,a.tui_num,a.orgoods_id,a.order_id,a.dcfh_status,a.sh_status,a.fh_status,a.shou_status,a.check_timeout,a.shoptui_timeout,a.yhfh_timeout,a.yhshou_timeout,a.shop_id,b.shop_name')
                ->join('sp_shops b','a.shop_id = b.id','INNER')
                ->where('a.shop_id',$shopId)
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

                    $orderes[$k]['open_source_goods'] = $openSourceGoods;

                    $orderes[$k]['orgoods']['thumb_url'] = url_format($orderes[$k]['orgoods']['thumb_url'],$webconfig['weburl']);
                    if($v['apply_status'] == 0 && $v['check_timeout'] <= time()){
                        // 启动事务
                        Db::startTrans();
                        try{
                            if($v['thfw_id'] == 1){
                                $shoptui_timeout = time()+$ordouts['shoptui_timeout']*24*3600;
                                Db::name('th_apply')->update(array('apply_status'=>1,'agree_time'=>time(),'shoptui_timeout'=>$shoptui_timeout,'id'=>$v['id']));
                            }elseif(in_array($v['thfw_id'], array(2,3))){
                                $yhfh_timeout = time()+$ordouts['yhfh_timeout']*24*3600;
                                Db::name('th_apply')->update(array('apply_status'=>1,'agree_time'=>time(),'yhfh_timeout'=>$yhfh_timeout,'id'=>$v['id']));
                            }

                            if(in_array($v['thfw_id'], array(1,2))){
                                $th_status = 2;
                            }elseif($v['thfw_id'] == 3){
                                $th_status = 6;
                            }

                            if(!empty($th_status)){
                                Db::name('order_goods')->update(array('th_status'=>$th_status,'id'=>$v['orgoods_id']));
                            }

                            // 提交事务
                            Db::commit();
                        } catch (\Exception $e) {
                            // 回滚事务
                            Db::rollback();
                        }
                    }elseif($v['thfw_id'] == 1 && $v['apply_status'] == 1 && $v['shoptui_timeout'] <= time()){
                        $orgoods = Db::name('order_goods')->where('id',$v['orgoods_id'])->field('goods_id,goods_attr_id,hd_type,hd_id')->find();
                        if($orgoods){
                            // 启动事务
                            Db::startTrans();
                            try{
                                Db::name('th_apply')->update(array('apply_status'=>3,'com_time'=>time(),'id'=>$v['id']));
                                Db::name('order_goods')->update(array('th_status'=>4,'id'=>$v['orgoods_id']));
                                $ordergoods = Db::name('order_goods')->where('id','neq',$v['orgoods_id'])->where('order_id',$v['order_id'])->where('th_status','in','0,1,2,3,5,6,7,8')->field('id')->find();
                                if(!$ordergoods){
                                    $orders = Db::name('order')->where('id',$v['order_id'])->find();
                                    if($orders){
                                        Db::name('order')->where('id',$v['order_id'])->update(array('order_status'=>2,'shouhou'=>0,'can_time'=>time()));
                                        if($orders['coupon_id']){
                                            Db::name('member_coupon')->where('user_id',$orders['user_id'])->where('coupon_id',$orders['coupon_id'])->where('is_sy',1)->where('shop_id',$orders['shop_id'])->update(array('is_sy'=>0));
                                        }
                                    }
                                }else{
                                    $ordergoodres = Db::name('order_goods')->where('id','neq',$v['orgoods_id'])->where('order_id',$v['order_id'])->where('th_status','in','1,2,3,5,6,7')->field('id')->find();

                                    if($ordergoodres){
                                        $shouhou = 1;
                                    }else{
                                        $shouhou = 0;
                                    }

                                    if($shouhou == 0){
                                        $orders = Db::name('order')->where('id',$v['order_id'])->find();
                                        if($orders){
                                            $zdsh_time = time()+$ordouts['zdqr_sh_time']*24*3600;
                                            Db::name('order')->where('id',$v['order_id'])->update(array('shouhou'=>0,'zdsh_time'=>$zdsh_time));
                                        }
                                    }
                                }

                                if(in_array($orgoods['hd_type'],array(0,2,3))){
                                    $prokc = Db::name('product')->where('goods_id',$orgoods['goods_id'])->where('goods_attr',$orgoods['goods_attr_id'])->find();
                                    if($prokc){
                                        Db::name('product')->where('goods_id',$orgoods['goods_id'])->where('goods_attr',$orgoods['goods_attr_id'])->setInc('goods_number', $v['tui_num']);
                                    }
                                }elseif($orgoods['hd_type'] == 1){
                                    $hdactivitys = Db::name('seckill')->where('id',$orgoods['hd_id'])->find();
                                    if($hdactivitys){
                                        Db::name('seckill')->where('id',$orgoods['hd_id'])->setInc('stock',$v['tui_num']);
                                        Db::name('seckill')->where('id',$orgoods['hd_id'])->setDec('sold',$v['tui_num']);
                                    }
                                }

                                // 提交事务
                                Db::commit();
                            } catch (\Exception $e) {
                                // 回滚事务
                                Db::rollback();
                            }
                        }
                    }elseif($v['thfw_id'] == 2 && $v['apply_status'] == 1 && $v['dcfh_status'] == 1 && $v['sh_status'] == 1 && $v['shoptui_timeout'] <= time()){
                        $orgoods = Db::name('order_goods')->where('id',$v['orgoods_id'])->field('goods_id,goods_attr_id,hd_type,hd_id')->find();
                        if($orgoods){
                            // 启动事务
                            Db::startTrans();
                            try{
                                Db::name('th_apply')->update(array('apply_status'=>3,'com_time'=>time(),'id'=>$v['id']));
                                Db::name('order_goods')->update(array('th_status'=>4,'id'=>$v['orgoods_id']));
                                $ordergoods = Db::name('order_goods')->where('id','neq',$v['orgoods_id'])->where('order_id',$v['order_id'])->where('th_status','in','0,1,2,3,5,6,7,8')->field('id')->find();
                                if(!$ordergoods){
                                    $orders = Db::name('order')->where('id',$v['order_id'])->find();
                                    if($orders){
                                        Db::name('order')->where('id',$v['order_id'])->update(array('order_status'=>2,'shouhou'=>0,'can_time'=>time()));
                                        if($orders['coupon_id']){
                                            Db::name('member_coupon')->where('user_id',$orders['user_id'])->where('coupon_id',$orders['coupon_id'])->where('is_sy',1)->where('shop_id',$orders['shop_id'])->update(array('is_sy'=>0));
                                        }
                                    }
                                }else{
                                    $ordergoodres = Db::name('order_goods')->where('id','neq',$v['orgoods_id'])->where('order_id',$v['order_id'])->where('th_status','in','1,2,3,5,6,7')->field('id')->find();

                                    if($ordergoodres){
                                        $shouhou = 1;
                                    }else{
                                        $shouhou = 0;
                                    }

                                    if($shouhou == 0){
                                        $orders = Db::name('order')->where('id',$v['order_id'])->find();
                                        if($orders){
                                            $zdsh_time = time()+$ordouts['zdqr_sh_time']*24*3600;
                                            Db::name('order')->where('id',$v['order_id'])->update(array('shouhou'=>0,'zdsh_time'=>$zdsh_time));
                                        }
                                    }
                                }

                                if(in_array($orgoods['hd_type'],array(0,2,3))){
                                    $prokc = Db::name('product')->where('goods_id',$orgoods['goods_id'])->where('goods_attr',$orgoods['goods_attr_id'])->find();
                                    if($prokc){
                                        Db::name('product')->where('goods_id',$orgoods['goods_id'])->where('goods_attr',$orgoods['goods_attr_id'])->setInc('goods_number', $v['tui_num']);
                                    }
                                }elseif($orgoods['hd_type'] == 1){
                                    $hdactivitys = Db::name('seckill')->where('id',$orgoods['hd_id'])->find();
                                    if($hdactivitys){
                                        Db::name('seckill')->where('id',$orgoods['hd_id'])->setInc('stock',$v['tui_num']);
                                        Db::name('seckill')->where('id',$orgoods['hd_id'])->setDec('sold',$v['tui_num']);
                                    }
                                }

                                // 提交事务
                                Db::commit();
                            } catch (\Exception $e) {
                                // 回滚事务
                                Db::rollback();
                            }
                        }
                    }elseif(in_array($v['thfw_id'], array(2,3)) && $v['apply_status'] == 1 && $v['dcfh_status'] == 0 && $v['yhfh_timeout'] <= time()){
                        $orders = Db::name('order')->where('id',$v['order_id'])->where('state',1)->where('fh_status',1)->field('id')->find();
                        if($orders){
                            // 启动事务
                            Db::startTrans();
                            try{
                                Db::name('th_apply')->update(array('apply_status'=>4,'che_time'=>time(),'id'=>$v['id']));
                                Db::name('order_goods')->update(array('th_status'=>0,'id'=>$v['orgoods_id']));

                                $ordergoods = Db::name('order_goods')->where('id','neq',$v['orgoods_id'])->where('order_id',$v['order_id'])->where('th_status','in','1,2,3,5,6,7')->field('id')->find();

                                if($ordergoods){
                                    $shouhou = 1;
                                }else{
                                    $shouhou = 0;
                                }

                                if($shouhou == 0){
                                    $orders = Db::name('order')->where('id',$v['order_id'])->find();
                                    if($orders){
                                        $zdsh_time = time()+$ordouts['zdqr_sh_time']*24*3600;
                                        Db::name('order')->where('id',$v['order_id'])->update(array('shouhou'=>0,'zdsh_time'=>$zdsh_time));
                                    }
                                }

                                // 提交事务
                                Db::commit();
                            } catch (\Exception $e) {
                                // 回滚事务
                                Db::rollback();
                            }
                        }
                    }elseif($v['thfw_id'] == 3 && $v['apply_status'] == 1 && $v['dcfh_status'] == 1 && $v['sh_status'] == 1 && $v['fh_status'] == 1 && $v['shou_status'] == 0 && $v['yhshou_timeout'] <= time()){
                        // 启动事务
                        Db::startTrans();
                        try{
                            Db::name('th_apply')->update(array('shou_status'=>1,'apply_status'=>3,'shou_time'=>time(),'com_time'=>time(),'id'=>$v['id']));
                            Db::name('order_goods')->update(array('th_status'=>8,'id'=>$v['orgoods_id']));

                            $ordergoods = Db::name('order_goods')->where('id','neq',$v['orgoods_id'])->where('order_id',$v['order_id'])->where('th_status','in','1,2,3,5,6,7')->field('id,th_status')->find();

                            if($ordergoods){
                                $shouhou = 1;
                            }else{
                                $shouhou = 0;
                            }

                            if($shouhou == 0){
                                $orders = Db::name('order')->where('id',$v['order_id'])->find();
                                if($orders){
                                    $zdsh_time = time()+$ordouts['zdqr_sh_time']*24*3600;
                                    Db::name('order')->where('id',$v['order_id'])->update(array('shouhou'=>0,'zdsh_time'=>$zdsh_time));
                                }
                            }

                            // 提交事务
                            Db::commit();
                        } catch (\Exception $e) {
                            // 回滚事务
                            Db::rollback();
                        }
                    }
                }
            }
        }
        datamsg(200,'获取订单信息成功',set_lang($orderes));
    }

    //获取物流公司信息
    public function getLogistics(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $psres = Db::name('logistics')->where('is_show',1)->field('id,log_name')->order('sort asc')->select();
        datamsg(200, '获取物流公司列表信息成功',$psres);
    }

    //订单详情
    public function getOrderInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(empty($shopId)){
            datamsg(400,'缺少商家id参数');
        }
        if(!input('post.order_num')){
            datamsg(400,'缺少订单号');
        }
        $order_num = input('post.order_num');
        $orders = Db::name('order')
            ->alias('a')
            ->field('a.id,a.ordernumber,a.contacts,a.telephone,a.province,a.city,a.zf_type,a.area,a.address,a.goods_price,a.freight,a.youhui_price,a.coupon_id,a.coupon_price,a.coupon_str,a.total_price,a.beizhu,a.state,a.pay_time,a.fh_status,a.fh_time,a.order_status,a.shouhou,a.is_show,a.coll_time,a.can_time,a.ping,a.order_type,a.pin_type,a.pin_id,a.zong_id,a.shop_id,a.addtime,a.zdsh_time,a.time_out,a.source_type,b.order_number,c.shop_name,w.id as wid,w.psnum,w.ps_id,a.user_dakuan_status')
            ->join('sp_order_zong b','a.zong_id = b.id','LEFT')
            ->join('order_wuliu w','a.id = w.order_id','LEFT')
            ->join('sp_shops c','a.shop_id = c.id','LEFT')
            ->where('a.ordernumber',$order_num)
            ->where('a.shop_id',$shopId)
            ->where('a.is_show',1)
            ->find();
        if(!$orders){
            datamsg(400,'找不到相关订单');
        }
        //判断无货源模式
        $openSourceGoods = get_config_value('open_source_goods');
        $orders['open_source_goods'] = $openSourceGoods;
        if(in_array($orders['zf_type'],[6,7])){
            $orders['usdt_img'] = db('order_usdt')->where('order_number',$orders['order_number'])->value('usdt_img');
        }else{
            $orders['usdt_img'] = '';
        }

        $orders['paytype'] = get_pay_type($orders['zf_type']);
        //物流
        $orders['logistics'] = "";
        $wltype = Db::name('logistics')->field("log_name")->where('id',$orders['ps_id'])->find();
        if($wltype){
            $orders['logistics'] = $wltype['log_name'];
        }

        if($orders['pay_time']){
            $orders['pay_time'] = date('Y-m-d H:i:s',$orders['pay_time']);
        }

        if($orders['fh_time']){
            $orders['fh_time'] = date('Y-m-d H:i:s',$orders['fh_time']);
        }

        if($orders['coll_time']){
            $orders['coll_time'] = date('Y-m-d H:i:s',$orders['coll_time']);
        }

        if($orders['can_time']){
            $orders['can_time'] = date('Y-m-d H:i:s',$orders['can_time']);
        }

        if($orders['addtime']){
            $orders['addtime'] = date('Y-m-d H:i:s',$orders['addtime']);
        }

        if($orders['state'] == 0 && $orders['fh_status'] == 0 && $orders['order_status'] == 0 && $orders['is_show'] == 1){
            $orders['order_zt'] = "待付款";
            $orders['filter'] = 1;
            if($orders['time_out'] > time()){
                $orders['sytime'] = time2string($orders['time_out']-time());
            }else{
                $orders['sytime'] = '';
            }
        }elseif($orders['state'] == 1 && $orders['fh_status'] == 0 && $orders['order_status'] == 0 && $orders['is_show'] == 1){
            if($orders['open_source_goods'] == 0){
                $orders['order_zt'] = "待发货";
            }else{
                if($orders['source_type'] == 1){
                    $orders['order_zt'] = "待申请发货";
                }elseif($orders['source_type'] == 2){
                    $orders['order_zt'] = "待平台发货";
                }
            }

            $orders['filter'] = 2;
        }elseif($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 0 && $orders['is_show'] == 1){
            $orders['order_zt'] = "待收货";
            $orders['filter'] = 3;
            if($orders['sysh_time'] > time()){
                $orders['sysh_time'] = time2string($orders['zdsh_time']-time());
            }else{
                $orders['sysh_time'] = '';
            }
        }elseif($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 1 && $orders['is_show'] == 1){
            $orders['order_zt'] = "已完成";
            $orders['filter'] = 4;
        }elseif($orders['order_status'] == 2 && $orders['is_show'] == 1){
            $orders['order_zt'] = "已关闭";
            $orders['filter'] = 5;
        }elseif($orders['order_status'] == 3 && $orders['is_show'] == 1){
            $orders['order_zt'] = "已取消";
            $orders['filter'] = 6;
        }

        $orders['pinzhuangtai'] = 0;

        if($orders['state'] == 1 && $orders['fh_status'] == 0 && $orders['order_status'] == 0 && $orders['order_type'] == 2 && $orders['is_show'] == 1){
            $pinzts = Db::name('pintuan')
                ->where('id',$orders['pin_id'])
                ->where('state',1)
                ->field('id,pin_num,tuan_num,pin_status,timeout')
                ->find();
            if($pinzts){
                if($pinzts['pin_status'] == 0){
                    $order_assembleres = Db::name('order_assemble')
                        ->where('pin_id',$pinzts['id'])
                        ->where('order_id',$orders['id'])
                        ->where('state',1)
                        ->where('tui_status',0)
                        ->find();
                    if($order_assembleres){
                        $orders['pinzhuangtai'] = 1;
                    }else{
                        $orders['pinzhuangtai'] = 2;
                    }
                }elseif($pinzts['pin_status'] == 2){
                    $orders['pinzhuangtai'] = 2;
                }
            }else{
                $orders['pinzhuangtai'] = 2;
            }
        }

        $orders['goodsinfo'] = Db::name('order_goods')
            ->where('order_id',$orders['id'])
            ->field('id,goods_id,goods_name,thumb_url,goods_attr_str,real_price,goods_num,th_status,order_id')
            ->select();
        foreach($orders['goodsinfo'] as $thKey=>$thValue){
            $th_apply = Db::name("th_apply")
                ->where("orgoods_id",$thValue['id'])
                ->field('id,th_number,th_content,th_reason,fh_status,apply_status,thfw_id,dcfh_status,sh_status,contacts,telephone,shengshiqu,address')
                ->find();
            $wulius = array();
            if($th_apply['thfw_id'] == 3 && $th_apply['dcfh_status'] == 1 && $th_apply['sh_status'] == 1){
                $wulius = Db::name('huan_wuliu')
                    ->alias('a')
                    ->field('a.*,b.log_name,b.telephone')
                    ->join('sp_logistics b','a.ps_id = b.id','LEFT')
                    ->where('a.th_id',$th_apply['id'])
                    ->find();
                $th_apply['telephone'] = $wulius ? $wulius['telephone'] : '';
                $th_apply['log_name'] = $wulius ?$wulius['log_name'] : '';
                $th_apply['ps_id'] = $wulius ? $wulius['ps_id'] : '';
                $th_apply['psnum'] = $wulius ? $wulius['psnum'] : '';
            }
            $orders['goodsinfo'][$thKey]['th_apply'] = $th_apply;
        }

        $webconfig = $this->webconfig;

        foreach ($orders['goodsinfo'] as $key => $val){
            $orders['goodsinfo'][$key]['thumb_url'] = url_format($val['thumb_url'],$webconfig['weburl']);
        }
        $orders['wulius'] = "";
        if($orders['fh_status'] == 1){
            $order_wulius = Db::name('order_wuliu')
                ->alias('a')
                ->field('a.id,a.psnum,b.log_name,b.telephone')
                ->join('sp_logistics b','a.ps_id = b.id','LEFT')
                ->where('a.order_id',$orders['id'])
                ->find();
            if($order_wulius){
                $orders['wulius'] = $order_wulius;
            }
        }
        //获取物流信息
        $orders['psres'] = Db::name('logistics')->where('is_show',1)->field('id,log_name')->order('sort asc')->select();

        datamsg(200,'获取订单详情成功',set_lang($orders));
    }


    //保存物流信息
    public function savewuliu(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $data = input('post.');
        if(!$data['ps_id']) {
            datamsg(400, '物流公司不能为空');
        }

        if(!$data['psnum']) {
            datamsg(400, '配送单号不能为空');
        }

        if(!$data['id']) {
            datamsg(400, '订单不能为空');
        }

        $wuliu_infos = Db::name('order_wuliu')->where('psnum',$data['psnum'])->find();
        if($wuliu_infos){
            datamsg(400, '运单号已存在');
        }
        $logs = Db::name('logistics')->where('id',$data['ps_id'])->find();
        if(!$logs){
            datamsg(400, '物流信息错误，保存失败');
        }
        $orders = Db::name('order')->where('id',$data['id'])->where('shop_id',$shopId)->where('state',1)->where('order_status',0)->field('id,order_type,pin_id,pin_type')->find();

        if(!$orders) {
            datamsg(400, '订单信息错误，保存失败',$data['id']);
        }
        if($orders['order_type'] == 2){
            $pintuans = Db::name('pintuan')->where('id',$orders['pin_id'])->where('state',1)->where('pin_status',1)->field('id')->find();
            if(!$pintuans){
                datamsg(400, '拼团未完成，保存失败');
            }
        }

        $wulius = Db::name('order_wuliu')->where('order_id',$data['id'])->find();

        // 启动事务
        Db::startTrans();
        try{
            if($wulius){
                $count = Db::name('order_wuliu')->update(array('ps_id'=>$data['ps_id'],'psnum'=>$data['psnum'],'id'=>$wulius['id']));
            }else{
                $lastId = Db::name('order_wuliu')->insertGetId(array('ps_id'=>$data['ps_id'],'psnum'=>$data['psnum'],'order_id'=>$data['id']));
            }
            // 提交事务
            Db::commit();
            datamsg(200, '保存物流信息成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '保存信息失败');
        }



    }

    //商家申请发货
    public function applyGoods(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $orderId = input('post.id');
        if(!$orderId){
            datamsg(400, '缺少订单参数');
        }

        $orderGoodss= db('order_goods')->where('order_id',$orderId)->select();
        $totalPrice = 0;
        foreach ($orderGoodss as $k => $v){
            $totalPrice += ($v['price'] * $v['goods_num']);
            $goodsInfo = db('goods')->where('id',$v['goods_id'])->find();
            if(empty($v['goods_attr_str'])){
                // $totalPrice += db('goods')->where('id',$goodsInfo['related_goods_id'])->value('shop_price') * $v['goods_num'];
                // if(!$totalPrice){
                //     datamsg(400, '产品库商品不存在，无法申请发货');
                // }
                $goods = db('goods')->where('id',$goodsInfo['related_goods_id'])->find();
                if(!$goods){
                    datamsg(400, '产品库商品不存在，无法申请发货');
                }
            }else{
                $option_title = [];
                $goodsAttrStr = explode(";",$v['goods_attr_str']);
                foreach ($goodsAttrStr as $k1 => $v1){
                    $v1 = explode(":", $v1);
                    $option_title[] = $v1[1];
//                    $num = intval(strripos($v1,':'));
//                    $option_title[] = mb_substr($v1,$num+1);
                    //多规格申请发货，我们的没有出现这个问题，下面注释的是修改别人的记录
                    // $attrStr = explode(":",$v1);
                    // $title[] = isset($attrStr[1]) && !empty($attrStr[1]) ? $attrStr[1] : '';
                }
                $title = implode('+',$option_title);
                $goodsOption =  db('goods_option')->where(['goods_id'=>$goodsInfo['related_goods_id'],'title'=>$title])->find();
                if(!$goodsOption){
                    $title = implode(',',$option_title);
                    $goodsOption =  db('goods_option')->where(['goods_id'=>$goodsInfo['related_goods_id'],'title'=>$title])->find();
                    if(!$goodsOption){
                        $title = implode(':',$option_title);
                        $goodsOption =  db('goods_option')->where(['goods_id'=>$goodsInfo['related_goods_id'],'title'=>$title])->find();
                        if(!$goodsOption){
                            datamsg(400, '产品库商品不存在，无法申请发货');
                        }
                    }
                }
                // if($goodsOption['is_seckill'] == 1){
                //     $totalPrice += $goodsOption['seckill_price']  * $v['goods_num'];
                // }elseif($goodsOption['assemble_price'] == 1){
                //     $totalPrice += $goodsOption['assemble_price'] * $v['goods_num'];
                // }elseif($goodsOption['is_integral'] == 1){
                //     $totalPrice += $goodsOption['integral_price']  * $v['goods_num'];
                // }else{
                //     $totalPrice += $goodsOption['shop_price']  * $v['goods_num'];
                // }
            }
        }
        $shopWallet=db('shop_wallet')->where('shop_id',$shopId)->find();
        if($totalPrice > $shopWallet['price']){
            datamsg(400, '商家余额不足，请充值后申请发货！');
        }

        // 启动事务
        Db::startTrans();
        try{

            //处理商家钱包明细
            db('shop_wallet')->where('shop_id',$shopId)->setDec('price',$totalPrice);
            $data = [];
            $data['de_type'] = 2;
            $data['zc_type'] = 2;
            $data['price'] = $totalPrice;
            $data['order_type'] = 1;
            $data['order_id'] = $orderId;
            $data['shop_id'] = $shopId;
            $data['wat_id'] = $shopWallet['id'];
            $data['time'] = time();

            db('shop_detail')->insertGetId($data);


            //处理平台钱包明细
            db('pt_wallet')->where('id',1)->setInc('price',$totalPrice);
            $ptData = [];
            $ptData['de_type'] = 1;
            $ptData['sr_type'] = 2;
            $ptData['price'] = $totalPrice;
            $ptData['order_type'] = 6;
            $ptData['order_id'] = $orderId;
            $ptData['shop_id'] = $shopId;
            $ptData['wat_id'] = 1;
            $ptData['time'] = time();

            db('pt_detail')->insertGetId($ptData);

            db('order')->where('id',$orderId)->update(['source_type'=>2,'shop_price'=>$totalPrice]);
            // 提交事务
            Db::commit();
            datamsg(200, '申请发货成功！');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '申请发货失败！');
        }

    }

    //发货
    public function fachu(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $id = input('post.id');
        if(!$id) {
            datamsg(400, '缺少订单信息，发货失败!');
        }
        $orders = Db::name('order')->where('id',$id)->where('shop_id',$shopId)->where('state',1)->where('fh_status',0)->where('order_status',0)->field('*')->find();
        if(!$orders){
            datamsg(400, '找不到相关待发货订单，发货失败');
        }
        $ordouts = Db::name('order_timeout')->where('id',1)->find();

        if($orders['order_type'] == 2){
            $pintuans = Db::name('pintuan')->where('id',$orders['pin_id'])->where('state',1)->where('pin_status',1)->field('id')->find();
            if(!$pintuans){
                datamsg(400, '拼团未完成，发货失败');
            }
        }

        if($orders['shouhou'] != 0){
            datamsg(400, '订单存在商品在申请退款中，请处理后发货');
        }
        $order_goodres = Db::name('order_goods')->where('order_id',$orders['id'])->field('th_status')->select();
        if(!$order_goodres){
            datamsg(400, '订单异常，发货失败');
        }
        foreach ($order_goodres as $v){
            if(in_array($v['th_status'], array(1,2))){
                datamsg(400, '订单存在商品在申请退款中，请处理后发货');
            }
        }
        $wulius = Db::name('order_wuliu')->where('order_id',$id)->find();
        if(!$wulius){
            datamsg(400, '请先保存物流信息，发货失败');
        }

        // 启动事务
        Db::startTrans();
        try{
            $zdsh_time = time()+$ordouts['zdqr_sh_time']*24*3600;
            $count = Db::name('order')->update(array('fh_status'=>1,'fh_time'=>time(),'zdsh_time'=>$zdsh_time,'id'=>$id));

            //物流
            if(substr($wulius['psnum'],0,2) == 'NG'){
                $seturl = get_config_value("self_express");
                $orders['express_no'] = $wulius['psnum'];
                https_request($seturl,$orders);
            }

            // 提交事务
            Db::commit();
            datamsg(200, '发货成功！');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '发货失败！');
        }
    }

    //确认打款
    public function payment(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(!input('post.order_id')){
            datamsg(400, '缺少订单信息，打款失败');
        }

        $order_id = input('post.order_id');
        $orders = Db::name('order')->where('id',$order_id)->where('shop_id',$shopId)->where('state',1)->where('user_dakuan_status',0)->where('order_status',3)->find();
        $orderGoodss = Db::name('order_goods')->where('order_id',$orders['id'])->find();
        if(!$orders){
            datamsg(400, '找不到相关待发货订单，打款失败');
        }

        // 启动事务
        Db::startTrans();
        try{
            Db::name('order')->update(array('user_dakuan_status'=>1,'user_dakuan_time'=>time(),'id'=>$order_id));
            //余额支付
            if($orders['zf_type'] == 3){
                $detailData = [];
                $shopDetailData = [];
                //未发货退款包含运费，已发货不包含运费
                if($orders['state'] == 1 && $orders['fh_status'] == 0){
                    $price      =    $orders['goods_price'] + $orders['freight'];
                }
                //未发货直接取消的订单将用户钱包明细的状态改为5，取消订单
                if($orders['order_status'] == 3 && $orders['fh_status'] == 0){
                    $detailData['sr_type']     =    5;
                }else{
                    $detailData['sr_type']     =    2;
                }
                //处理用户钱包及明细
                $watId = Db::name('wallet')->where('user_id',$orders['user_id'])->value('id');

                $detailData['de_type']     =    1;
                $detailData['order_id']    =    $orders['zong_id'];
                $detailData['price']       =    $price;
                $detailData['order_type']  =    4;
                $detailData['user_id']     =    $orders['user_id'];
                $detailData['wat_id']      =    $watId;
                $detailData['time']        =    time();

                Db::name('detail')->insert($detailData);
                Db::name('wallet')->where('user_id',$orders['user_id'])->setInc('price', $price);

                //后台为申请发货，用户退款
                if($orders['source_type'] == 2){
                    //处理商户钱包及明细
                    $shopWatId = Db::name('shop_wallet')->where('shop_id',$orders['shop_id'])->value('id');
                    $shopDetailData['de_type']     =    2;
                    $shopDetailData['zc_type']     =    2;
                    $shopDetailData['price']       =    $price;
                    $shopDetailData['order_type']  =    4;
                    $shopDetailData['order_id']    =    $orders['zong_id'];
                    $shopDetailData['shop_id']     =    $orders['shop_id'];
                    $shopDetailData['wat_id']      =    $shopWatId;
                    $shopDetailData['time']        =    time();

                    Db::name('shop_detail')->insert($shopDetailData);
                    Db::name('shop_wallet')->where('shop_id',$orders['shop_id'])->setInc('price', $price);
                }
            }

            //处理积分商品退还积分
            if($orderGoodss['hd_type'] == 2){
                Db::name('member')->where('id',$orders['user_id'])->setInc('integral',$orderGoodss['integral']);
            }
            // 提交事务
            Db::commit();
            datamsg(200, '打款成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '打款失败');
        }
    }

    //删除订单
    public function delete(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(!input('id') && is_array(input('id'))){
            datamsg(400, '删除失败');
        }

        $id = input('id');
        $orders = Db::name('order')->where('id',$id)->where('shop_id',$shopId)->where('order_status',2)->field('id')->find();

        if(!$orders){
            datamsg(400, '未关闭订单不可删除');
        }

        // 启动事务
        Db::startTrans();
        try{
            Db::name('order')->where('id',$id)->delete();
            // 提交事务
            Db::commit();
            datamsg(200, '删除成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '删除失败');
        }

    }

    public function search(){
        $shopId = session('shopsh_id');

        if(input('post.keyword') != ''){
            cookie('shopor_keyword',input('post.keyword'),7200);
        }else{
            cookie('shopor_keyword',null);
        }

        if(input('post.pro_id') != ''){
            cookie("shopor_pro_id", input('post.pro_id'), 7200);
        }

        if(input('post.city_id') != ''){
            cookie("shopor_city_id", input('post.city_id'), 7200);
        }

        if(input('post.area_id') != ''){
            cookie("shopor_area_id", input('post.area_id'), 7200);
        }

        if(input('post.order_type') != ''){
            cookie("shopor_order_type", input('post.order_type'), 7200);
        }

        if(input('post.order_zt') != ''){
            cookie("shopor_order_zt", input('post.order_zt'), 7200);
        }

        if(input('post.zf_type') != ''){
            cookie("shopor_zf_type", input('post.zf_type'), 7200);
        }

        if(input('post.starttime') != ''){
            $shoporstarttime = strtotime(input('post.starttime'));
            cookie('shoporstarttime',$shoporstarttime,7200);
        }

        if(input('post.endtime') != ''){
            $shoporendtime = strtotime(input('post.endtime'));
            cookie('shoporendtime',$shoporendtime,7200);
        }

        $where = array();
        $where['a.shop_id'] = $shopId;

        if(cookie('shopor_keyword')){
            $where['a.ordernumber'] = cookie('shopor_keyword');
        }


        if(cookie('shopor_pro_id') != ''){
            $proid = (int)cookie('shopor_pro_id');
            if($proid != 0){
                $where['a.pro_id'] = $proid;
            }
        }

        if(cookie('shopor_city_id') != ''){
            $cityid = (int)cookie('shopor_city_id');
            if($cityid != 0){
                $where['a.city_id'] = $cityid;
            }
        }

        if(cookie('shopor_area_id') != ''){
            $areaid = (int)cookie('shopor_area_id');
            if($areaid != 0){
                $where['a.area_id'] = $areaid;
            }
        }

        $nowtime = time();

        if(cookie('shopor_order_type') != ''){
            $order_type = (int)cookie('shopor_order_type');
            if($order_type != 0){
                switch($order_type){
                    //普通订单
                    case 1:
                        $where['a.order_type'] = 1;
                        break;
                    //拼团订单
                    case 2:
                        $where['a.order_type'] = 2;
                        break;
                }
            }
        }

        if(cookie('shopor_order_zt') != ''){
            $order_zt = (int)cookie('shopor_order_zt');

            if($order_zt != 0){
                switch($order_zt){
                    //待发货
                    case 1:
                        $where['a.state'] = 1;
                        $where['a.fh_status'] = 0;
                        $where['a.order_status'] = 0;
                        break;
                    //已发货
                    case 2:
                        $where['a.state'] = 1;
                        $where['a.fh_status'] = 1;
                        $where['a.order_status'] = 0;
                        break;
                    //已完成
                    case 3:
                        $where['a.state'] = 1;
                        $where['a.fh_status'] = 1;
                        $where['a.order_status'] = 1;
                        break;
                    //待支付
                    case 4:
                        $where['a.state'] = 0;
                        $where['a.fh_status'] = 0;
                        $where['a.order_status'] = 0;
                        break;
                    //已关闭
                    case 5:
                        $where['a.state'] = 0;
                        $where['a.order_status'] = 2;
                        break;
                }
            }
        }

        if(cookie('shopor_zf_type') != ''){
            $zf_type = (int)cookie('shopor_zf_type');
            if($zf_type != 0){
                switch($zf_type){
                    //支付宝支付
                    case 1:
                        $where['a.zf_type'] = 1;
                        break;
                    //微信支付
                    case 2:
                        $where['a.zf_type'] = 2;
                        break;
                    //余额支付
                    case 3:
                        $where['a.zf_type'] = 3;
                        break;
                    //银行卡支付
                    case 5:
                        $where['a.zf_type'] = 5;
                        break;
                    //USDTTRC20支付
                    case 6:
                        $where['a.zf_type'] = 6;
                        break;
                    //USDTERC20支付
                    case 7:
                        $where['a.zf_type'] = 7;
                        break;
                }
            }
        }

        if(cookie('shoporendtime') && cookie('shoporstarttime')){
            $where['a.addtime'] = array(array('egt',cookie('shoporstarttime')), array('lt',cookie('shoporendtime')));
        }

        if(cookie('shoporstarttime') && !cookie('shoporendtime')){
            $where['a.addtime'] = array('egt',cookie('shoporstarttime'));
        }

        if(cookie('shoporendtime') && !cookie('shoporstarttime')){
            $where['a.addtime'] = array('lt',cookie('shoporendtime'));
        }

        $list = Db::name('order')->alias('a')->field('a.*,b.user_name,b.phone,c.pro_name,d.city_name,u.area_name')->join('sp_member b','a.user_id = b.id','LEFT')->join('sp_province c','a.pro_id = c.id','LEFT')->join('sp_city d','a.city_id = d.id','LEFT')->join('sp_area u','a.area_id = u.id','LEFT')->where($where)->order('a.addtime desc')->paginate(25);

        $page = $list->render();

        $prores = Db::name('province')->field('id,pro_name,zm')->order('sort asc')->select();

        if(cookie('shopor_pro_id')){
            $cityres = Db::name('city')->where('pro_id',cookie('shopor_pro_id'))->field('id,city_name,zm')->order('sort asc')->select();
        }

        if(cookie('shopor_pro_id') && cookie('shopor_city_id')){
            $areares = Db::name('area')->where('city_id',cookie('shopor_city_id'))->field('id,area_name,zm')->select();
        }

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $search = 1;

        if(cookie('shopor_pro_id') != ''){
            $this->assign('pro_id',cookie('shopor_pro_id'));
        }
        if(cookie('shopor_city_id') != ''){
            $this->assign('city_id',cookie('shopor_city_id'));
        }
        if(cookie('shopor_area_id') != ''){
            $this->assign('area_id',cookie('shopor_area_id'));
        }

        if(cookie('shoporstarttime')){
            $this->assign('starttime',cookie('shoporstarttime'));
        }

        if(cookie('shoporendtime')){
            $this->assign('endtime',cookie('shoporendtime'));
        }

        if(!empty($cityres)){
            $this->assign('cityres',$cityres);
        }

        if(!empty($areares)){
            $this->assign('areares',$areares);
        }

        if(cookie('shopor_keyword')){
            $this->assign('keyword',cookie('shopor_keyword'));
        }

        if(cookie('shopor_order_type') != ''){
            $this->assign('order_type',cookie('shopor_order_type'));
        }

        if(cookie('shopor_order_zt') != ''){
            $this->assign('order_zt',cookie('shopor_order_zt'));
        }

        if(cookie('shopor_zf_type') != ''){
            $this->assign('zf_type',cookie('shopor_zf_type'));
        }

        $this->assign('search',$search);
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('prores',$prores);
        $this->assign('filter',10);
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //USDT支付审核
    public function usdtCheck(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(!input('post.order_id')){
            datamsg(400, '缺少订单信息，确认支付失败');
        }

        $order_id = input('post.order_id');

        $orders = Db::name('order')->where('id',$order_id)->where('shop_id',$shopId)->where('state',0)->where('zf_type','in',[6,7])->where('order_status',0)->find();
        if(!$orders){
            datamsg(400, '订单信息错误');
        }

        // 启动事务
        Db::startTrans();
        try{
            db('order')->where('id',$order_id)->update(['state'=>1,'pay_time'=>time()]);
            // 提交事务
            Db::commit();
            datamsg(200, '确认支付成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '确认支付失败');
        }


    }

    //银行卡支付审核
    public function cardCheck(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(!input('post.order_id')){
            datamsg(400, '缺少订单信息，确认支付失败');
        }

        $order_id = input('post.order_id');

        $orders = Db::name('order')->where('id',$order_id)->where('shop_id',$shopId)->where('state',0)->where('zf_type',5)->where('order_status',0)->find();
        if(!$orders){
            datamsg(400, '订单信息错误');
        }
        // 启动事务
        Db::startTrans();
        try{
            db('order')->where('id',$order_id)->update(['state'=>1,'pay_time'=>time()]);
            // 提交事务
            Db::commit();
            datamsg(200, '确认支付成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '确认支付失败');
        }

    }




    //商家审核退换申请
    public function applyStatusChecked(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_id = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        if(empty($shop_id) || $shop_id == 0){
            datamsg(400,'缺少商家id参数');
        }

        if(request()->isPost()){
            if(input('post.th_id')){
                if(input('post.apply_status') && in_array(input('post.apply_status'), array(1,2))){
                    $th_id = input('post.th_id');
                    $apply_status = input('post.apply_status');
                    $applys = Db::name('th_apply')->where('id',$th_id)->where('shop_id',$shop_id)->where('apply_status',0)->find();
                    if($applys){
                        $ordouts = Db::name('order_timeout')->where('id',1)->find();

                        if($applys['thfw_id'] == 1){
                            $orders = Db::name('order')->where('id',$applys['order_id'])->where('state',1)->field('id,fh_status')->find();
                            if($orders['fh_status'] == 0 && $apply_status == 2){
                                datamsg(400, '未发货订单不允许拒绝仅退款申请');
                            }
                        }

                        switch ($apply_status){
                            case 1:
                                // 启动事务
                                Db::startTrans();
                                try{
                                    if($applys['thfw_id'] == 1){
                                        $shoptui_timeout = time()+$ordouts['shoptui_timeout']*24*3600;
                                        Db::name('th_apply')->update(array('apply_status'=>$apply_status,'agree_time'=>time(),'shoptui_timeout'=>$shoptui_timeout,'id'=>$th_id));
                                    }elseif(in_array($applys['thfw_id'], array(2,3))){
                                        $yhfh_timeout = time()+$ordouts['yhfh_timeout']*24*3600;
                                        Db::name('th_apply')->update(array('apply_status'=>$apply_status,'agree_time'=>time(),'yhfh_timeout'=>$yhfh_timeout,'id'=>$th_id));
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
                                if(input('post.refuse_reason')){
                                    $refude_reason = input('post.refuse_reason');
                                    // 启动事务
                                    Db::startTrans();
                                    try{
                                        $count = Db::name('th_apply')->update(array('apply_status'=>$apply_status,'refuse_reason'=>$refude_reason,'refuse_time'=>time(),'id'=>$th_id));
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
                                }else{
                                    datamsg(400, '请填写拒绝原因');
                                }
                                break;
                        }
                    }else{
                        datamsg(400, '退换申请信息错误，操作失败');
                    }
                }else{
                    datamsg(400, '请选择同意或拒绝');
                }
            }else{
                datamsg(400, '缺少退换申请信息，操作失败');
            }
        }
    }




    //商家完成退换申请
    public function applyComplete(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(empty($shopId) || $shopId == 0){
            datamsg(400,'缺少商家id参数');
        }
        if(request()->isPost()){
            if(input('post.th_id')){
                $th_id = input('post.th_id');
                $applys = Db::name('th_apply')->where(function ($query) use ($th_id,$shopId){
                    $query->where('id',$th_id)->where('shop_id',$shopId)->where('thfw_id',1)->where('apply_status',1)->where('shoptui_timeout','gt',time());
                })->whereOr(function ($query) use ($th_id,$shopId){
                    $query->where('id',$th_id)->where('shop_id',$shopId)->where('thfw_id',2)->where('apply_status',1)->where('dcfh_status',1)->where('sh_status',1)->where('shoptui_timeout','gt',time());
                })->find();

                if($applys){
                    $ordouts = Db::name('order_timeout')->where('id',1)->find();

                    $orgoods = Db::name('order_goods')->where('id',$applys['orgoods_id'])->field('goods_id,goods_attr_id,hd_type,hd_id')->find();
                    if($orgoods){
                        // 启动事务
                        Db::startTrans();
                        try{
                            Db::name('th_apply')->update(array('apply_status'=>3,'com_time'=>time(),'id'=>$th_id));
                            $ordergoods = Db::name('order_goods')->where('id','eq',$applys['orgoods_id'])->where('order_id',$applys['order_id'])->where('th_status','in','0,1,2,3,5,6,7,8')->field('id,th_status,integral,hd_type')->find();
                            $orders = Db::name('order')->where('id',$applys['order_id'])->find();
                            if(!$ordergoods){
                                if($orders){
                                    Db::name('order')->where('id',$applys['order_id'])->update(array('order_status'=>2,'shouhou'=>0,'can_time'=>time()));
                                    if($orders['coupon_id']){
                                        Db::name('member_coupon')->where('user_id',$orders['user_id'])->where('coupon_id',$orders['coupon_id'])->where('is_sy',1)->where('shop_id',$orders['shop_id'])->update(array('is_sy'=>0));
                                    }
                                    Db::name('order_goods')->update(array('th_status'=>4,'id'=>$applys['orgoods_id']));
                                }
                            }else{
                                $ordergoodres = Db::name('order_goods')->where('id','eq',$applys['orgoods_id'])->where('order_id',$applys['order_id'])->where('th_status','in','1,2,3,5,6,7')->field('id')->find();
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
                                    datamsg(400, '取消订单退款失败');
                                }
                            }

                            //微信支付
                            if($orders['zf_type'] == 2){

                                $wechatePay = Factory::payment($this->wechatPayConfig);
                                $result = $wechatePay->refund->byOutTradeNumber($orderZong['order_number'], $applys['th_number'], $orderZong['total_price']*100, $applys['tui_price']*100,['refund_desc' => '订单退款']);
                                if($result['result_code'] !='SUCCESS'){
                                    datamsg(400, '打款失败');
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
                                $shopWatId = Db::name('shop_wallet')->where('shop_id',$applys['shop_id'])->value('id');
                                $shopDetailData = [];
                                $shopDetailData['de_type']     =    2;
                                $shopDetailData['zc_type']     =    2;
                                $shopDetailData['price']       =    $applys['tui_price'];
                                $shopDetailData['order_type']  =    4;
                                $shopDetailData['order_id']    =    $applys['order_id'];
                                $shopDetailData['shop_id']     =    $applys['shop_id'];
                                $shopDetailData['wat_id']      =    $shopWatId;
                                $shopDetailData['time']        =    time();

                                Db::name('shop_detail')->insert($shopDetailData);
                                Db::name('shop_wallet')->where('shop_id',$applys['shop_id'])->setInc('price', $detailData['price']);
                            }
                            //处理积分商品退还积分
                            if($ordergoods['hd_type'] == 2){
                                Db::name('member')->where('id',$applys['user_id'])->setInc('integral',$ordergoods['integral']);
                                $data = [];
                                $data['user_id'] = $orders['user_id'];
                                $data['integral'] = $ordergoods['integral'];
                                $data['type'] = 15;
                                $data['order_id'] = $orders['id'];
                                $data['class'] = 0;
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
                    }else{
                        datamsg(400, '找不到相关退换商品');
                    }
                }else{
                    datamsg(400, '退换申请信息错误，操作失败');
                }
            }else{
                datamsg(400, '缺少退换申请信息，操作失败');
            }
        }
    }



    //保存物流信息
    public function afterSavewuliu(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_id = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(empty($shop_id) || $shop_id == 0){
            datamsg(400,'缺少商家id参数');
        }

        if(request()->isPost()){
            if(input('post.ps_id') && input('post.psnum') && input('post.th_id')){
                $ps_id = input('post.ps_id');
                $psnum = input('post.psnum');
                $th_id = input('post.th_id');
                $wuliu_infos = Db::name('huan_wuliu')->where('psnum',$psnum)->find();
                if(!$wuliu_infos){
                    $logs = Db::name('logistics')->where('id',$ps_id)->find();
                    $applys = Db::name('th_apply')->where('id',$th_id)->where('shop_id',$shop_id)->where('thfw_id',3)->where('apply_status',1)->where('dcfh_status',1)->where('sh_status',1)->field('id')->find();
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
            if($value['status']){
                datamsg(200, $value['mess']);
            }else{
                datamsg(400, $value['mess']);
            }
        }
    }




    public function afterFahuo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_id = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(empty($shop_id) || $shop_id == 0){
            datamsg(400,'缺少商家id参数');
        }
        if(request()->isPost()){
            if(input('post.th_id')){
                $th_id = input('post.th_id');
                $applys = Db::name('th_apply')->where('id',$th_id)->where('shop_id',$shop_id)->where('thfw_id',3)->where('apply_status',1)->where('dcfh_status',1)->where('sh_status',1)->where('fh_status',0)->field('id')->find();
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
            if($value['status']){
                datamsg(200, $value['mess']);
            }else{
                datamsg(400, $value['mess']);
            }
        }
    }


    //商家确认收货
    public function qrshouhuo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_id = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        if(empty($shop_id) || $shop_id == 0){
            datamsg(400,'缺少商家id参数');
        }

        if(request()->isPost()){
            if(input('post.th_id')){
                $th_id = input('post.th_id');
                $applys = Db::name('th_apply')->where('id',$th_id)->where('shop_id',$shop_id)->where('thfw_id','in','2,3')->where('apply_status',1)->where('dcfh_status',1)->where('sh_status',0)->find();
                if($applys){
                    $ordouts = Db::name('order_timeout')->where('id',1)->find();

                    if($applys['thfw_id'] == 2){
                        $shoptui_timeout = time()+$ordouts['shoptui_timeout']*24*3600;
                        $count = Db::name('th_apply')->update(array('sh_status'=>1,'sh_time'=>time(),'shoptui_timeout'=>$shoptui_timeout,'id'=>$th_id));
                    }elseif($applys['thfw_id'] == 3){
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
            if($value['status']){
                datamsg(200, $value['mess']);
            }else{
                datamsg(400, $value['mess']);
            }
        }
    }

}
