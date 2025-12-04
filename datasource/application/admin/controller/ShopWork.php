<?php

namespace app\admin\controller;

use think\Db;

class ShopWork extends Common{

    public function lst(){
        $where = [];
        $filter = input('filter') ? input('filter') : 10;
        switch ($filter){
            case 1:
                //待回复
                $where['a.status'] = ['=',1];
                break;
            case 2:
                //已回复
                $where['a.status'] = ['=',2];
                break;
        }

        $keyword = input('keyword') ? input('keyword') : '';
        if ($keyword){
            $where['b.shop_name'] = ['like','%' . $keyword . '%'];
        }

        $list = Db::name('shop_work')->alias('a')
            ->join('shops b','a.shop_id = b.id')
            ->field('a.id,a.number,a.status,a.time,b.shop_name')
            ->where($where)
            ->order('time','desc')
            ->paginate(25);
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
            'filter'=>$filter,
            'keyword'=>$keyword
        ));
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    public function detail(){
        $id = input('id');

        $work = Db::name('shop_work')->where('id',$id)->find();
        $shop_name = Db::name('shops')->where('id',$work['shop_id'])->value('shop_name');

        $list = Db::name('work_reply')->where('work_id',$id)->order(['time'=>'asc','id'=>'asc'])->select();

        $this->assign('shop_name',$shop_name);
        $this->assign('list',$list);
        $this->assign('id',$id);
        return $this->fetch();
    }

    public function reply(){
        $id = input('id');
        $content = input('content');

        //最后一条回复记录
        $work = Db::name('work_reply')
            ->where('work_id',$id)
            ->order('time','desc')
            ->limit(1)
            ->find();

        // 启动事务
        Db::startTrans();
        try {
            //添加工单内容
            Db::name('work_reply')->insert([
                'content'=>$content,
                'work_id'=>$id,
                'type'=>2,
                'pid'=>$work['id'],
                'time'=>time(),
            ]);

            //更改工单处理状态
            Db::name('shop_work')->where('id',$id)->update(['status'=>2]);

            // 提交事务
            Db::commit();
            $value = array('status'=>1,'mess'=>'回复成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            $value = array('status'=>0,'mess'=>'回复失败');
        }
        return json($value);
    }
}