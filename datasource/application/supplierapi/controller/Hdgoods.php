<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use think\Db;

class Hdgoods extends Common{
    //列表
    public function getGoodsList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }


        $page = input('post.page', 1);
        $keyword = input('post.keyword');

        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }

        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;

        $where = array();
        $where['a.shop_id'] = $supplierId;
        $where['a.onsale'] = 1;
        $where['a.is_recycle'] = 0;
        if(!empty($keyword)){
            $where['a.goods_name'] = array('like', '%' . $keyword . '%');
        }

        if(input('goods_id')){
            $goods_id = input('goods_id');
            $where['a.id'] = array('neq',$goods_id);
        }

        //获取所有活动商品good_id
        $data = [];
        $goodsIdRes = [];
        $res = [];
        $where1 = [];
        $where1['shop_id'] = $supplierId;
        $where1['start_time'] = array('elt',time());
        $where1['end_time'] = array('gt',time());
        $where1['is_show'] = 1;

        $data[] = db('seckill')->where('hd_bs','in',[0,1])->where('checked','in',[0,1])->field('goods_id')->select();
        $data[] = db('assemble')->where('hd_bs','in',[0,1])->where('checked','in',[0,1])->field('goods_id')->select();
        $data[] = db('integral_shop')->where('is_show',1)->where('checked','in',[0,1])->field('goods_id')->select();
        $promtionRes = db('promotion')->where($where1)->field('info_id')->select();

        foreach ($promtionRes as $k => $v){
            $res[]= explode(",",$v['info_id']);
        }

        foreach ($data as $k => $v){
            foreach ($v as $k1 => $v1){
                array_push($goodsIdRes , $v1['goods_id']);
            }
        }

        foreach ($res as $k => $v){
            foreach ($v as $k1 => $v1){
                array_push($goodsIdRes , intval($v1));
            }
        }

        //查询数据
        $list = Db::name('goods')->alias('a')->field('a.id,a.goods_name,a.thumb_url,a.shop_price,a.hasoption,b.cate_name')->join('sp_category b','a.cate_id = b.id','LEFT')->where($where)->whereNotIn('a.id',$goodsIdRes)->order('a.addtime desc')->limit($offset,$perpage)->select();

        foreach ($list as $k => $v){
            $list[$k]['thumb_url'] = url_format($v['thumb_url'],$webconfig['weburl']);
            if($v['hasoption'] == 1){

                $list[$k]['option'] = Db::name('goods_option')->where('goods_id', $v['id'])->order('id asc')->select();
                $goodsSpecs = db('goods_spec')->where('goods_id',$v['id'])->column('title');
                foreach ($list[$k]['option'] as $k1 => $v1){
                    $list[$k]['option'][$k1]['new_title'] = explode(',', $v1['title']);
                    $list[$k]['option'][$k1]['new_goods_specs'] = $goodsSpecs;
                }
            }
        }
        datamsg(200, '获取商品信息成功',$list);
    }

    //搜索
    public function search(){
        $supplierId = session('shopsh_id');

        if(input('post.keyword') != ''){
            cookie('hdgoods_name',input('post.keyword'),3600);
        }else{
            cookie('hdgoods_name',null);
        }

        if(input('post.cate_id') != ''){
            cookie('hdgoods_cate_id',input('post.cate_id'),3600);
        }

        if(input('post.goods_id') != ''){
            cookie('hd_goods_id',input('post.goods_id'),3600);
        }

        $cateres = Db::name('shop_cate')->where('shop_id',$supplierId)->field('id,cate_name,pid')->order('sort asc')->select();

        $where = array();
        $where['a.shop_id'] = $supplierId;
        $where['a.onsale'] = 1;

        if(cookie('hd_goods_id')){
            $where['a.id'] = array('neq',cookie('hd_goods_id'));
        }

        if(cookie('hdgoods_name')){
            $where['a.goods_name'] = cookie('hdgoods_name');
        }

        if(cookie('hdgoods_cate_id') != ''){
            //(int)将cookie字符串强制转换成整型
            $cid = (int)cookie('hdgoods_cate_id');
            if($cid != 0){
                $cateId = array();
                $cateId = get_all_child($cateres, $cid);
                $cateId[] = $cid;
                $cateId = implode(',', $cateId);
                $where['a.shcate_id'] = array('in',$cateId);
            }
        }

        //获取所有活动商品good_id
        $data = [];
        $goodsIdRes = [];
        $res = [];
        $where1 = [];
        $where1['shop_id'] = $supplierId;
        $where1['start_time'] = array('elt',time());
        $where1['end_time'] = array('gt',time());
        $where1['is_show'] = 1;

        $data[] = db('seckill')->where('hd_bs',1)->field('goods_id')->select();
        $data[] = db('assemble')->where('hd_bs',1)->field('goods_id')->select();
        $data[] = db('integral_shop')->where('is_show',1)->field('goods_id')->select();
        $promtionRes = db('promotion')->where($where1)->field('info_id')->select();

        foreach ($promtionRes as $k => $v){
            $res[]= explode(",",$v['info_id']);
        }

        foreach ($data as $k => $v){
            foreach ($v as $k1 => $v1){
                array_push($goodsIdRes , $v1['goods_id']);
            }
        }

        foreach ($res as $k => $v){
            foreach ($v as $k1 => $v1){
                array_push($goodsIdRes , intval($v1));
            }
        }


        $list = Db::name('goods')->alias('a')->field('a.id,a.goods_name,a.thumb_url,a.shop_price,b.shop_name,c.cate_name')->join('sp_shops b','a.shop_id = b.id','LEFT')->join('sp_category c','a.cate_id = c.id','LEFT')->where($where)->whereNotIn('a.id',$goodsIdRes)->order('a.addtime desc')->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        if(cookie('hd_goods_id')){
            $goods_id = cookie('hd_goods_id');
        }else{
            $goods_id = '';
        }

        $search = 1;

        if(cookie('hdgoods_name')){
            $this->assign('keyword',cookie('hdgoods_name'));
        }

        $this->assign('goods_id',$goods_id);
        $this->assign('cate_id', $cid);
        $this->assign('cateres',recursive($cateres));
        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', $pnum);
        $this->assign('search',$search);
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

}
