<?php

namespace app\admin\controller;

use think\Db;
use app\admin\model\BalanceRecord as RecordModel;

class BalanceRecord extends Common{

    public function lst(){
        $where = [];
        $keywords = input('keyword');
        $type = input('type') ? (int)input('type') : 0;
        $status = input('status') ? (int)input('status') : 0;
        if (input('keyword') != ''){
            $keywords = input('keyword');
            $where['b.user_name|b.email'] = ['like',"%{$keywords}%"];
        }
        if ($type > 0){
            $where['a.type'] = $type;
        }
        if ($status > 0){
            $where['a.status'] = $status;
        }
        if (input('user_id')){
            $where['b.id'] = input('user_id');
        }
        $list = Db::name('balance_record')->alias('a')
            ->join('member b','a.uid = b.id')
            ->join('admin c','a.admin_id = c.id','LEFT')
            ->field('a.id,a.create_time,a.amount,a.old_balance,a.new_balance,a.status,a.type,a.ip,b.user_name,c.username')
            ->where($where)
            ->order('a.id','DESC')
            ->paginate(20,false,['query'=>request()->param()])
            ->each(function ($v){
                $v['type'] = RecordModel::$TYPE[$v['type']];
                $v['status'] = RecordModel::$STATUS[$v['status']];
                return $v;
            });
        $count = $list->count();
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $this->assign(array(
            'list'=>$list,
            'page'=>$page,
            'pnum'=>$pnum,
            'count'=>$count,
            'keyword'=>$keywords,
            'type'=>$type,
            'status'=>$status,
            'user_id'=>input('user_id'),
            'type_arr'=>RecordModel::$TYPE,
        ));
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }
}
