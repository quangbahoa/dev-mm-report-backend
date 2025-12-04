<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use app\supplierapi\model\Comment as CommentModel;
use think\Db;

class Comment extends Common{
    public function getCommentList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }

        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;
        $filter = input('filter');
        
        if(!$filter || !in_array($filter, array(1,2,3))){
            $filter = 3;
        }
    
        $where = array();
        
        switch ($filter){
            case 1:
                $where = array('a.shop_id'=>$supplierId,'a.checked'=>1);
                break;
            case 2:
                $where = array('a.shop_id'=>$supplierId,'a.checked'=>2);
                break;
            case 3:
                $where = array('a.shop_id'=>$supplierId);
                break;
        }
        $webconfig = $this->webconfig;
        $list = Db::name('comment')->alias('a')->field('a.*,b.goods_name,b.thumb_url,b.goods_attr_str,c.user_name,c.phone')->join('sp_order_goods b','a.orgoods_id = b.id','LEFT')->join('sp_member c','a.user_id = c.id','LEFT')->where($where)->order('a.time desc')->limit($offset,$perpage)->select();
        foreach ($list as $k => $v){
            $images = Db::name('comment_pic')->where('com_id',$v['id'])->select();
            $item = array();

            if($images){
                foreach ($images as $ik=>$iv){
                    $item['images'][] = url_format($iv['img_url'],$webconfig['weburl']);
                }
            }
            $list[$k]['images'] = $item;
        }
        datamsg(200, '获取商品评论成功',$list);
    }

    public function getByIdCommentInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $id = input('post.id');
        $coms = Db::name('comment')->alias('a')->field('a.*,b.goods_name,b.thumb_url,b.goods_attr_str,c.user_name,c.phone,d.shop_name')->join('sp_order_goods b','a.orgoods_id = b.id','LEFT')->join('sp_member c','a.user_id = c.id','LEFT')->join('sp_shops d','a.shop_id = d.id','LEFT')->where('a.id',$id)->where('a.shop_id',$supplierId)->find();
        if(!$coms){
            datamsg(400, '参数错误');
        }
        $coms['images'] = Db::name('comment_pic')->where('com_id',$id)->select();
        if($coms['images']){
            foreach ($coms['images'] as $ik=>$iv){
                $coms['images'][$ik]['img_url'] = $iv['img_url'];
            }
        }
        datamsg(200, '获取评论信息成功',$coms);

    }

    public function search(){
        $supplierId = session('shopsh_id');
        
        if(input('post.keyword') != ''){
            cookie('shoppj_keyword',input('post.keyword'),7200);
        }else{
            cookie('shoppj_keyword',null);
        }
    
        if(input('post.pj_zt') != ''){
            cookie("shoppj_zt", input('post.pj_zt'), 7200);
        }
    
        if(input('post.starttime') != ''){
            $shoppjstarttime = strtotime(input('post.starttime'));
            cookie('shoppjstarttime',$shoppjstarttime,3600);
        }
    
        if(input('post.endtime') != ''){
            $shoppjendtime = strtotime(input('post.endtime'));
            cookie('shoppjendtime',$shoppjendtime,3600);
        }
    
        $where = array();
        $where['a.shop_id'] = $supplierId;
        
        if(cookie('shoppj_zt') != ''){
            $pj_zt = (int)cookie('shoppj_zt');
            if($pj_zt != 0){
                switch($pj_zt){
                    //正常
                    case 1:
                        $where['a.checked'] = 1;
                        break;
                    //撤销
                    case 2:
                        $where['a.checked'] = 2;
                        break;
                }
            }
        }
    
        if(cookie('shoppj_keyword')){
            $where['a.content'] = array('like','%'.cookie('shoppj_keyword').'%');
        }
    
        if(cookie('shoppjendtime') && cookie('shoppjstarttime')){
            $where['a.time'] = array(array('egt',cookie('shoppjstarttime')), array('lt',cookie('shoppjendtime')));
        }
    
        if(cookie('shoppjstarttime') && !cookie('shoppjendtime')){
            $where['a.time'] = array(array('egt',cookie('shoppjstarttime')));
        }
    
        if(cookie('shoppjendtime') && !cookie('shoppjstarttime')){
            $where['a.time'] = array(array('lt',cookie('shoppjendtime')));
        }
    
        $list = Db::name('comment')->alias('a')->field('a.*,b.goods_name,b.goods_attr_str,c.user_name,c.phone')->join('sp_order_goods b','a.orgoods_id = b.id','LEFT')->join('sp_member c','a.user_id = c.id','LEFT')->where($where)->order('a.time desc')->paginate(25);
        $page = $list->render();
    
        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $search = 1;
    
        if(cookie('shoppjstarttime')){
            $this->assign('starttime',cookie('shoppjstarttime'));
        }
    
        if(cookie('shoppjendtime')){
            $this->assign('endtime',cookie('shoppjendtime'));
        }
    
        if(cookie('shoppj_keyword')){
            $this->assign('keyword',cookie('shoppj_keyword'));
        }
    
        if(cookie('shoppj_zt') != ''){
            $this->assign('pj_zt',cookie('shoppj_zt'));
        }
        $this->assign('search',$search);
        $this->assign('pnum', $pnum);
        $this->assign('filter',3);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    public function getByIdChecked(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $data = input('post.');
        $comment = db('comment')->where('id',$data['id'])->find();
        if(!$comment){
            datamsg(400, '参数错误');
        }
        // 启动事务
        Db::startTrans();
        try {
            $count = Db::name('comment')->where('id',$data['id'])->update(['checked'=>$data['checked']]);
            // 提交事务
            Db::commit();
            datamsg(200, '修改状态成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '修改状态失败');
        }
    }
}
?>