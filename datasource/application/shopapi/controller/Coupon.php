<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;

class Coupon extends Common{
    //获取优惠券列表
    public function getCouponList(){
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
        
        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3,5))){
            $filter = 5;
        }
        
        $where = array();
        $where['shop_id'] = $shopId;
        
        switch($filter){
            case 1:
                $where['onsale'] = 1;
                break;
            case 2:
                $where['onsale'] = 0;
                break;
            case 3:
                $where['end_time'] = array('elt',time()-3600*24);
                break;
        }
        
        $list = Db::name('coupon')->where($where)->field('id,man_price,dec_price,start_time,end_time,addtime,onsale,checked,sort')->order('sort asc')->limit($offset,$perpage)->select();

        if($list){
            foreach ($list as $key => $val){
                if($val['end_time'] <= time()-3600*24){
                    $list[$key]['zhuangtai'] = 2;
                }else{
                    $list[$key]['zhuangtai'] = 1;
                }
            }
        }

        datamsg(200, '获取优惠券信息成功',$list);
    }
    //获取回收站优惠券列表
    public function getCouponHsList(){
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

        $where = array();
        $where['shop_id'] = $shopId;
        $where['is_recycle'] = 1;
        $where['onsale'] = 0;
        $list = Db::name('coupon')->where($where)->field('id,man_price,dec_price,start_time,end_time,addtime,onsale,checked,sort')->order('sort asc')->limit($offset,$perpage)->select();

        if($list){
            foreach ($list as $key => $val){
                if($val['end_time'] <= time()-3600*24){
                    $list[$key]['zhuangtai'] = 2;
                }else{
                    $list[$key]['zhuangtai'] = 1;
                }
            }
        }

        datamsg(200, '获取回收站优惠券信息成功',$list);

    }
    
    //修改状态
    public function gaibian(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $id = input('post.id');
        $name = input('post.name');
        $value = input('post.value');
        $coupons = Db::name('coupon')->where('id',$id)->where('shop_id',$shopId)->where('is_recycle',0)->where('checked',1)->find();
        if(!$coupons){
            datamsg(400, '优惠券参数错误');
        }

        // 启动事务
        Db::startTrans();
        try {
            $data[$name] = $value;
            $data['id'] = $id;
            $data['shop_id'] = $shopId;
            $count = Db::name('coupon')->where('id',$data['id'])->update($data);
            // 提交事务
            Db::commit();
            datamsg(200, '修改优惠券状态成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '修改优惠券状态失败');
        }
    }
    //新增优惠券
    public function postCoupon(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $data = input('post.');
        unset($data['client_id']);
        unset($data['api_token']);
        unset($data['token']);
        unset($data['device_token']);
        $data['shop_id'] = $shopId;
        $data['addtime'] = time();
        if($data['man_price'] < $data['dec_price']) {
            datamsg(400, '满金额须大于减金额');
        }
        if($data['start_time'] > $data['end_time']) {
            datamsg(400, '开始日期必须小于结束日期');
        }
        if(empty($data['id'])){
            $msg = '新增优惠券';
        }else{
            $msg = '修改状态';
        }
        // 启动事务
        Db::startTrans();
        try {
            $data['checked'] = 1;
            $data['shop_id'] = $shopId;
            if(empty($data['id'])){
                Db::name('coupon')->insert($data);
            }else{
                Db::name('coupon')->update($data);
            }



            // 提交事务
            Db::commit();
            datamsg(200, $msg.'成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, $msg.'失败');
        }
    }
    //获取优惠券详情
    public function getCouponInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(empty(input('id'))){
            datamsg(400, '缺少参数');
        }
        $coupons = Db::name('coupon')->where('id',input('id'))->where('shop_id',$shopId)->find();
        if(!$coupons){
            datamsg(400, '找不到相关信息');
        }
        datamsg(200, '获取优惠券详情成功',$coupons);
    }
    
    /*public function edit(){
        if(request()->isPost()){
            $shopId = session('shopsh_id');
            $data = input('post.');
            $data['shop_id'] = $shopId;
            
            if(input('post.id')){
                $coupons = Db::name('coupon')->where('id',$data['id'])->where('shop_id',$shopId)->where('is_recycle',0)->find();
                if($coupons){
                    $result = $this->validate($data,'Coupon');
                    if(true !== $result){
                        $value = array('status'=>0,'mess'=>$result);
                    }else{
                        if($coupons['checked'] == 2 && $data['onsale'] == 1){
                            $value = array('status'=>0,'mess'=>'违规优惠券不可上架');
                            return json($value);
                        }
                        
                        if($data['man_price'] > $data['dec_price']){
                            $start_time = strtotime($data['start_time']);
                            $end_time = strtotime($data['end_time']);
                            if($start_time < $end_time){
                                $data['start_time'] = $start_time;
                                $data['end_time'] = $end_time;
                                $count = Db::name('coupon')->where('id',$data['id'])->update($data);
                                if($count > 0){
                                    $value = array('status'=>1,'mess'=>'编辑成功');
                                }else{
                                    $value = array('status'=>0,'mess'=>'编辑失败');
                                }
                            }else{
                                $value = array('status'=>0,'mess'=>'开始时间不能大于结束时间');
                            }
                        }else{
                            $value = array('status'=>0,'mess'=>'满金额须大于减金额');
                        }
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'找不到相关信息');
                }
            }else{
                $value = array('status'=>0,'mess'=>'缺少参数');
            }
            return $value;
        }else{
            if(input('id')){
                $shopId = session('shopsh_id');
                $coupons = Db::name('coupon')->where('id',input('id'))->where('shop_id',$shopId)->where('is_recycle',0)->find();
                if($coupons){
                    if(input('s')){
                        $this->assign('search', input('s'));
                    }
                    $this->assign('pnum', input('page'));
                    $this->assign('filter',input('filter'));
                    $this->assign('coupons',$coupons);
                    return $this->fetch();
                }else{
                    $this->error('找不到相关信息');
                }
            }else{
                $this->error('缺少参数');
            }
        }        
    }*/
    //加入回收站
    public function recycleCoupon(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $id = input('id');
        if(empty($id) && is_array($id)) {
            datamsg(400, '未选中任何数据');
        }

        $coupons = Db::name('coupon')->where('id',$id)->where('shop_id',$shopId)->where('is_recycle',0)->find();

        if(!$coupons){
            datamsg(400, '找不到相关信息');
        }
        // 启动事务
        Db::startTrans();
        try {
            $count = Db::name('coupon')->where('id',$id)->where('shop_id',$shopId)->update(array('is_recycle'=>1,'onsale'=>0));
            // 提交事务
            Db::commit();
            datamsg(200, '加入回收站成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '加入回收站失败');
        }
    }

    //恢复回收站优惠券
    public function recoveryCoupon(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $id = input('id');
        if(empty($id) && is_array($id)){
            datamsg(400, '未选中任何数据');
        }
        $coupons = Db::name('coupon')->where('id',$id)->where('shop_id',$shopId)->where('is_recycle',1)->where('onsale',0)->find();
        if(!$coupons){
            datamsg(400, '找不到相关信息');
        }
        if($coupons['checked'] != 1){
            datamsg(400, '违规优惠券不可恢复');
        }
        // 启动事务
        Db::startTrans();
        try {
            $count = Db::name('coupon')->where('id',$id)->update(array('is_recycle'=>0));
            // 提交事务
            Db::commit();
            datamsg(200, '恢复优惠券成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '恢复优惠券失败');
        }
    }
    
    public function search(){
        $shopId = session('shopsh_id');
        
        if(input('post.keyword') != ''){
            cookie('cou_keyword',input('post.keyword'),7200);
        }else{
            cookie('cou_keyword',null);
        }
        
        if(input('post.starttime') != ''){
            $coustarttime = strtotime(input('post.starttime'));
            cookie('coustarttime',$coustarttime,7200);
        }else{
            cookie('coustarttime',null);
        }
        
        if(input('post.endtime') != ''){
            $couendtime = strtotime(input('post.endtime'));
            cookie('couendtime',$couendtime,7200);
        }else{
            cookie('couendtime',null);
        }
        
        if(input('post.onsale') != ''){
            cookie('couonsale',input('post.onsale'),7200);
        }
        
        $where = array();
        
        $where['shop_id'] = $shopId;
        $where['is_recycle'] = 0;
        
        if(cookie('cou_keyword')){
            $where['man_price'] = cookie('cou_keyword');
        }
        
        if(cookie('couendtime') && cookie('coustarttime')){
            $where['addtime'] = array(array('egt',cookie('coustarttime')), array('lt',cookie('couendtime')));
        }
        
        if(cookie('coustarttime') && !cookie('couendtime')){
            $where['addtime'] = array('egt',cookie('coustarttime'));
        }
        
        if(cookie('couendtime') && !cookie('coustarttime')){
            $where['addtime'] = array('lt',cookie('couendtime'));
        }
        
        if(cookie('couonsale') != ''){
            $couonsale = (int)cookie('couonsale');
            if(!empty($couonsale)){
                switch ($couonsale){
                    //上架
                    case 1:
                        $where['onsale'] = 1;
                        break;
                    //下架
                    case 2:
                        $where['onsale'] = 0;
                        break;
                    //已过期
                    case 3:
                        $where['end_time'] = array('elt',time()-3600*24);
                        break;
                }
            }
        }

        $list = Db::name('coupon')->where($where)->field('id,man_price,dec_price,start_time,end_time,addtime,onsale,checked,sort')->order('sort asc')->paginate(25);
        $page = $list->render();
        
        $listres = $list->toArray();
        $list = $listres['data'];
        
        if($list){
            foreach ($list as $key => $val){
                if($val['end_time'] <= time()-3600*24){
                    $list[$key]['zhuangtai'] = 2;
                }else{
                    $list[$key]['zhuangtai'] = 1;
                }
            }
        }
        
        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        
        $search = 1;
        
        if(cookie('coustarttime')){
            $this->assign('starttime',cookie('coustarttime'));
        }
        
        if(cookie('couendtime')){
            $this->assign('endtime',cookie('couendtime'));
        }
        
        if(cookie('cou_keyword')){
            $this->assign('keyword',cookie('cou_keyword'));
        }
        
        if(cookie('couonsale')){
            $this->assign('onsale',cookie('couonsale'));
        }
        
        $this->assign('search',$search);
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('filter',5);
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }        
    }
    
    public function paixu(){
        if(request()->isAjax()){
            $shopId = session('shopsh_id');
            if(input('post.ids') && input('post.sort')){
                $ids = input('post.ids');
                $sort = input('post.sort');
                $ids = explode(',', $ids);
                $sort = explode(',', $sort);
                foreach ($ids as $k => $v){
                    $coupons = Db::name('coupon')->where('id',$v)->where('shop_id',$shopId)->where('is_recycle',0)->find();
                    if($coupons){
                        Db::name('coupon')->where('id',$v)->update(array('sort'=>$sort[$k]));
                    }
                }
            }
            $value = array('status'=>1,'mess'=>'排序成功');
            return $value;
        }
    }
    
    
}