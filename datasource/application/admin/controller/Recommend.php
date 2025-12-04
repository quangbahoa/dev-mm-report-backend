<?php

namespace app\admin\controller;

use think\Db;
use think\Exception;

class Recommend extends Common{

    public function lst(){
        $where['a.recommend'] = 1;
        if (input('keyword') != ''){
            $keyword = input('keyword');
            $where['b.goods_name'] = ['like','%'.$keyword.'%'];
        }

        $list = Db::name('goods_shop')->alias('a')
            ->join('goods b','a.goods_id = b.id')
            ->join('shops c','a.shop_id = c.id')
            ->field('a.id,b.id as goods_id,b.goods_name,b.thumb_url,c.shop_name,c.open_status as shop_open_status,a.rec_sort')
            ->where($where)->order(['a.rec_sort'=>'DESC','a.id'=>'ASC'])
            ->paginate(10);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $this->assign('list',$list);
        $this->assign('page',$page);
        $this->assign('pnum',$pnum);
        $this->assign('keyword',!empty($keyword) ? $keyword : '');

        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //挑选推荐商品列表
    public function goods(){
        $keyword = input('keyword/s', '', 'trim');
        $cateId = input('cate_id/d',0, 'intval');


        $query = Db::name('goods_shop')->alias('goods_shop')
            ->join('goods goods','goods_shop.goods_id = goods.id')
            ->join('shops shops','goods_shop.shop_id = shops.id')
            ->join('category category','goods.cate_id = category.id')
            ->field('goods_shop.id,goods.id as goods_id,goods.goods_name,goods.thumb_url,category.cate_name,shops.shop_name,goods_shop.rec_sort')
            ->where('goods_shop.status', 1)
            ->where('shops.open_status', 1) // 店铺必须开启
            ->where('goods_shop.recommend', 2)
            ->order('goods_shop.rec_sort desc,goods_shop.id asc');

        if ($keyword !== '') {
            $query->where('goods.goods_name', 'like', "%{$keyword}%");
        }

        $cateres = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();

        if ($cateId > 0) {
            $query = $query->whereIn('goods.cate_id', array_merge([$cateId], get_all_child($cateres, $cateId)));
        }

        $list = $query->paginate(10,false,['query'=>request()->param()]);

        $this->assign('list', $list);
        $this->assign('page', $list->render());
        $this->assign('pnum', input('page/d',1));
        $this->assign('cateres', recursive($cateres));
        $this->assign('keyword',!empty($keyword) ? $keyword : '');

        if(request()->isAjax()){
            return $this->fetch('recommend/goods/ajaxpage');
        }
        return $this->fetch('recommend/goods/lst');
    }

    //增加推荐商品
    public function add(){
        $id = request()->post()['id'];

        if (!is_array($id)){
            $ids[] = $id;
        }else{
            $ids = $id;
        }
        // 启动事务
        Db::startTrans();
        try {
            foreach ($ids as $v){
                if (empty($v)){
                    continue;
                }
                $goods_id = Db::name('goods_shop')->where('id',$v)->value('goods_id');
                $is_recommend = Db::name('goods_shop')->where(['goods_id'=>$goods_id,'recommend'=>1])->find();
                if (!$is_recommend){
                    Db::name('goods_shop')->where(['id'=>$v])->update(['recommend'=>1]);
                }else{
                    throw new Exception('该商品已经添加【'.$goods_id.'】');
                }
            }
            //提交事务
            Db::commit();
            return ['code'=>1,'msg'=>'添加成功'];
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            return ['code'=>0,'msg'=>$e->getMessage()];
        }
    }

    //批量移除
    public function batchOnsale(){
        $ids  = input('get.')['ids'];
        foreach ($ids as $v){
            if (!empty($v)){
                Db::name('goods_shop')->where('id',$v)->update(['recommend'=>2]);
            }
        }
        return json(['status' => 1,'mess'=>'更新成功']);
    }

    //处理排序
    public function order(){
        $data = input('post.');
        if(!empty($data['sort'])){
            foreach ($data['sort'] as $key => $v){
                Db::name('goods_shop')->where('id',$key)->update(['rec_sort'=>$v]);
            }
            $value = array('status'=>1,'mess'=>'更新排序成功');
        }else{
            $value = array('status'=>0,'mess'=>'未修改任何排序');
        }
        return json($value);
    }
}
