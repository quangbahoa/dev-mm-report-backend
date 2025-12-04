<?php

namespace app\admin\controller;

use think\Db;

class ShopVacation extends Common{

    public function lst(){
        if (input('date')){
            $date_str = input('date');
            $date = strtotime(input('date'));
            $where['a.start'] = ['<=',$date];
            $where['a.end'] = ['>=',$date];
        }
        $filter = 1;
        if (input('filter')){
            $filter = input('filter');
            if ($filter == 2){
                $where['a.start'] = ['>',time()];
            }
            if ($filter == 3){
                $where['a.start'] = ['<=',time()];
                $where['a.end'] = ['>=',time()];
            }
            if ($filter == 4){
                $where['a.end'] = ['<',time()];
            }
        }
        if (input('shop_name')){
            $shop_id = Db::name('shops')
                ->where('shop_name','like','%'. input('shop_name') .'%')
                ->value('id');
            $where['shop_id'] = ['=',$shop_id];
        }
        $list = Db::name('shop_vacation')->alias('a')
            ->join('shops b','a.shop_id=b.id')
            ->field('a.*,b.shop_name')
            ->where($where)
            ->order(['a.start'=>'desc','id'=>'desc'])
            ->paginate(20)
            ->each(function ($v){
                if ($v['is_end'] == 1){
                    $v['status'] = 4;
                }else{
                    if ($v['start'] > time()){
                        $v['status'] = 1;
                    }elseif ($v['start'] < time() && $v['end'] > time()){
                        $v['status'] = 2;
                    }else{
                        $v['status'] = 3;
                    }
                }
                return $v;
            });
        $page = $list->render();
        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('filter', $filter);
        $this->assign('shop_name', input('shop_name'));
        $this->assign('date_str', $date_str ? $date_str : '');
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch();
        }
    }
}