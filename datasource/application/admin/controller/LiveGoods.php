<?php

namespace app\admin\controller;

use think\Db;

class LiveGoods extends Common{

    public function lst(){
        $where=[];
        $keyword = input('keyword');
        if ($keyword) {
            $where['b.goods_name|a.room'] = ['like', "%{$keyword}%"];
        }

        $list = Db::name('live_goods')->alias('a')
            ->join('goods b','a.goods_id = b.id','LEFT')
            ->field('a.*,b.goods_name,b.min_price,b.max_price')
            ->where($where)
            ->order('a.id desc')
            ->paginate(15);
        $page = $list->appends(request()->param())->render();
        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', $pnum);
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }
}