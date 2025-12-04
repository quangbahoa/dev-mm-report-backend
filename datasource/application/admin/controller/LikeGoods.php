<?php

namespace app\admin\controller;

use think\Db;
use think\Exception;

class LikeGoods extends Common{

    public function lst(){
        $where = [];
        if (input('keyword') != ''){
            url();
            $keyword = input('keyword');
            $where['title'] = ['like','%'.$keyword.'%'];
        }

        $start = input('start') != '' ? strtotime(input('start')) : '';
        $end = input('end') != '' ? strtotime(input('end')) : '';
        if ($start && !$end){
            $end = $start + 86400;
        }
        if ($end && !$start){
            $start = $end - 86400;
        }

        if ($start && $end){
            $where['start'] = ['>',$start];
            $where['end'] = ['<',$end];
        }

        $list = Db::name('like_goods')->where($where)->paginate(15)
            ->each(function ($v){
                $v['begin'] = 3;
                if (time() > $v['start'] && time() < $v['end']){
                    $v['begin'] = 1;
                }elseif ($v['start'] > time()){
                    $v['begin'] = 2;
                }
                $v['start'] = $v['start'] > 0 ? date('Y-m-d H:i:s',$v['start']) : '';
                $v['end'] = $v['end'] > 0 ? date('Y-m-d H:i:s',$v['end']) : '';
                return $v;
            });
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
        $this->assign('start',$start);
        $this->assign('end',$end);

        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //编辑/新增
    public function edit(){
        $id = input('id');
        if ($id){
            $info = Db::name('like_goods')->where('id',$id)->find();
            $goods = Db::name('goods_shop')->alias('a')
                ->join('goods b','a.goods_id = b.id','left')
                ->join('shops c','a.shop_id = c.id','left')
                ->join('category d','b.cate_id = d.id','left')
                ->field('a.id,b.id as goods_id,b.goods_name,b.thumb_url,d.cate_name,c.shop_name')
                ->where('like_id',$id)
                ->select();
        }
        $this->assign('info',!empty($info) ? $info : '');
        $this->assign('goods',!empty($goods) ? $goods : '');
        return $this->fetch('edit');
    }

    //保存
    public function post(){
        $id = input('id');
        $data = input('post.');
        $start = strtotime($data['start']);
        $end = strtotime($data['end']);
        if ($start > $end){
            return json(['status'=>0,'mess'=>'开始时间不能大于结束时间']);
        }
        if (empty($data['goods_shop_id'])){
            return json(['status'=>0,'mess'=>'商品不能为空']);
        }
        $like_goods = Db::name('like_goods')->where('id','<>',$id)->where('end','>',time())->find();
        if($like_goods){
            return json(['status'=>0,'mess'=>'已经有一个进行中优选好物活动']);
        }
        $ids = $data['goods_shop_id'];

        $goods_id_arr = Db::name('goods_shop')->whereIn('id',$ids)->column('goods_id');
        if (count($goods_id_arr) != count(array_unique($goods_id_arr))){
            return json(['status'=>0,'mess'=>'商品重复']);
        }

        if ($id){
            Db::name('like_goods')->where('id',$id)->update([
                'title'=>!empty($data['title']) ? $data['title'] : '',
                'start'=>$start,
                'end'=>$end,
            ]);
            Db::name('goods_shop')->whereIn('like_id',$id)->update(['like_id'=>0]);
            Db::name('goods_shop')->whereIn('id',$ids)->update(['like_id'=>$id]);
            ys_admin_logs('编辑优选好物', 'like_goods', $id);
            return json(['status'=>1,'mess'=>'编辑成功']);
        }else{
            $new_id = Db::name('like_goods')->insertGetId([
                'title'=>!empty($data['title']) ? $data['title'] : '',
                'start'=>$start,
                'end'=>$end,
            ]);
            Db::name('goods_shop')->whereIn('id',$ids)->update(['like_id'=>$new_id]);
            ys_admin_logs('新增优选好物', 'like_goods', $new_id);
            return json(['status'=>1,'mess'=>'新增成功']);
        }
    }

    //获取所有店铺商品
    public function get_goods(){
        $where = [];
        if(input('goods_shop_id')){
            $where['a.id'] = ['not in',input('goods_shop_id')];
        }
        $cateres = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();
        if (input('keyword') != ''){
            $keyword = input('keyword');
            $where['b.goods_name'] = ['like','%'.$keyword.'%'];
        }
        if(input('post.cate_id') > 0){
            $cid = (int)input('post.cate_id');
            if ($cid != 0) {
                $cateId             = get_all_child($cateres, $cid);
                $cateId[]           = $cid;
                $cateId             = implode(',', $cateId);
                $where['b.cate_id'] = array('in', $cateId);
            }
            $this->assign('cate_id', $cid);
        }

        $list = Db::name('goods_shop')->alias('a')
            ->join('goods b','a.goods_id = b.id')
            ->join('shops c','a.shop_id = c.id')
            ->join('category d', 'b.cate_id = d.id')
            ->field('a.id,b.id as goods_id,b.goods_name,b.thumb_url,d.cate_name,c.shop_name')
            ->where($where)->paginate(10,false,['query'=>request()->param()]);
        $page = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', $pnum);
        $this->assign('cateres', recursive($cateres));
        $this->assign('keyword',!empty($keyword) ? $keyword : '');

        if(request()->isAjax()){
            return $this->fetch('like_goods/goods/ajaxpage');
        }else{
            return $this->fetch('like_goods/goods/lst');
        }
    }

    //删除活动
    public function delete(){
        $id = input('id');
        if(!empty($id)){
            $info = Db::name('like_goods')->where('id',$id)->find();
            if($info){
                $count = Db::name('like_goods')->delete($id);
                if($count > 0){
                    $value = array('status'=>1,'mess'=>'删除成功');
                }else{
                    $value = array('status'=>0,'mess'=>'删除失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'找不到相关信息');
            }
        }else{
            $value = array('status'=>0,'mess'=>'未选中任何数据');
        }
        return json($value);
    }
}
