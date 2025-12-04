<?php

namespace app\admin\controller;

use think\Db;

class ShareOrder extends Common{

    //列表
    public function lst(){
        $where = [];
        $filter = input('filter');
        $keyword = input('keyword') ? input('keyword') : '';
        if (!empty($keyword)){
            $where['b.shop_name'] = ['like','%' . $keyword . '%'];
        }

        $list = Db::name('Order')->alias('a')
            ->join('shops b','a.shop_id=b.id')
            ->join('member c','a.user_id=c.id')
            ->join('member d','a.invite_code=d.recode')
            ->field('a.ordernumber,a.total_price,a.invite_code,a.invite_profit_amount,b.shop_name,c.user_name,d.user_name as invite_user_name,a.addtime,a.is_distribute')
            ->where($where)
            ->where('a.invite_code <> "" and a.invite_profit_amount>0')
            ->order(['a.id'=>'desc'])
            ->paginate(10,false,['query'=>request()->param()]);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $this->assign('filter',$filter);
        $this->assign('pnum',$pnum);
        $this->assign('keyword',$keyword);
        $this->assign('page',$page);// 赋值分页输出
        $this->assign('list',$list);// 赋值数据集
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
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
