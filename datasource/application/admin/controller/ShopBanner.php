<?php

namespace app\admin\controller;

use think\Db;

class ShopBanner extends Common{

    public function lst(){
        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3))){
            $filter = 1;
        }
        switch ($filter){
            case 2:
                $where['a.status'] = 1;
                break;
            case 3:
                $where['a.status'] = 2;
                break;
        }

        $list = Db::name('shop_banner')->alias('a')
            ->join('shops b','a.shop_id=b.id')
            ->field('a.*,b.shop_name')
            ->where($where)
            ->order(['a.is_on'=>'asc','a.apply_time'=>'asc','a.id'=>'asc'])
            ->paginate(20);
        $page = $list->render();
        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('filter',$filter);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch();
        }
    }

    //审核
    public function examine(){
        if(input('post.id') || input('post.status')){
            Db::name('shop_banner')
                ->where('id',input('post.id'))
                ->update([
                    'status'=>input('post.status'),
                    'examine_time'=>time(),
                ]);

            return json(['status'=>1,'mess'=>'成功']);
        }else{
            return json(['status'=>0,'mess'=>'缺少参数，编辑失败']);
        }
    }
}
