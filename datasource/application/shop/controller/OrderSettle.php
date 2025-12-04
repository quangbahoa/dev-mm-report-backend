<?php

namespace app\shop\controller;

use app\shop\controller\Common;
use think\Db;

class OrderSettle extends Common{

    //列表
    public function lst()
    {
        $shop_id = session('shopsh_id');

        $keyword = input('keyword/s', '', fn($val) => trim($val));

        $where = [];
        if ($keyword !== '') {
            $where['a.order_number'] = ['like', "%{$keyword}%"];
        }

        $list = Db::name('order_settle')->alias('a')
            ->join('shops b', 'a.shop_id=b.id')
            ->field('a.*,b.shop_name')
            ->where('a.shop_id', $shop_id)
            ->where($where)
            ->where('a.fee', '>=', 0)
            ->order(['a.id' => 'desc'])
            ->paginate(10, false, ['query' => request()->param()]);

        $this->assign('pnum', input('page/d', 1));
        $this->assign('page', $list->render());// 赋值分页输出
        $this->assign('list', $list);          // 赋值数据集
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }

    //详情
    public function detail(){
        $shop_id = input('shop_id');
        $date = input('date');
        if (empty($shop_id)){
            return json(['status'=>0,'mess'=>'参数错误']);
        }

        $list = Db::name('commission_shop')->alias('a')
            ->join('shops c','c.id=b.shop_id')
            ->field('a.price,c.shop_name')
            ->where('a.shop_id',$shop_id)
            ->order('a.id','desc')
            ->paginate(20);
        $page = $list->render();
        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', $pnum);

        if(request()->isAjax()){
            return $this->fetch('commission/detail/ajaxpage');
        }else{
            return $this->fetch('commission/detail/lst');
        }
    }
}
