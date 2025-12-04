<?php

namespace app\shopapi\controller;

use think\Db;

class ShopWork extends Common{

    //我的工单
    public function lst(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $size = input('param.size') ?  input('param.size') : 10;
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $filter = input('post.filter');
        if(!$filter || !in_array($filter, [1,2,3])){
            $filter = 1;
        }
        $where = [];
        if ($filter == 2){
            $where['a.status'] = 1;
        }elseif ($filter == 3){
            $where['a.status'] = 2;
        }

        $list = Db::name('shop_work')->alias('a')
            ->join('shops b','a.shop_id = b.id')
            ->field('a.id,b.logo,a.time,a.status')
            ->where('shop_id',$shopId)
            ->where($where)
            ->order('time','desc')
            ->paginate($size)
            ->each(function ($v){
                $v['content'] = Db::name('work_reply')
                    ->where('work_id',$v['id'])
                    ->order('time','desc')
                    ->limit(1)
                    ->value('content');
                return $v;
            });

        datamsg(200,'成功',set_lang($list));
    }

    //工单详情
    public function detail(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if(!input('post.id')){
            datamsg(400,'参数错误');
        }

        $size = input('param.size') ?  input('param.size') : 10;
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $info = Db::name('shop_work')->alias('a')
            ->join('shops b','a.shop_id = b.id')
            ->field('a.id,b.logo,a.status,a.number')
            ->where(['a.id'=>input('post.id'),'a.shop_id'=>$shopId])
            ->find();
        if (empty($info)){
            datamsg(400, '找不到相关信息');
        }

        $info['list'] = Db::name('work_reply')
            ->field('content,type,time')
            ->where('work_id',$info['id'])
            ->order('time','asc')
            ->paginate($size);

        datamsg(200,'成功',set_lang($info));
    }

    //添加工单
    public function add(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if(!input('post.content')){
            datamsg(400,'参数错误');
        }

        $number = date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
        // 启动事务
        Db::startTrans();
        try {
            //添加工单
            $id = Db::name('shop_work')->insertGetId([
                'number'=>$number,
                'shop_id'=>$shopId,
                'time'=>time(),
                'status'=>1,
            ]);
            //添加工单内容
            Db::name('work_reply')->insert([
                'content'=>input('post.content'),
                'work_id'=>$id,
                'type'=>1,
                'pid'=>0,
                'time'=>time(),
            ]);

            Db::commit();
            datamsg(200, '成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '失败');
        }
    }

    //回复工单
    public function reply(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if(!input('post.id') || !input('post.content')){
            datamsg(400,'参数错误');
        }

        //最后一条回复记录
        $work = Db::name('work_reply')
            ->where('work_id',input('post.id'))
            ->order('time','desc')
            ->limit(1)
            ->find();
        if (empty($work)){
            datamsg(400, '找不到相关信息');
        }

        // 启动事务
        Db::startTrans();
        try {
            //添加工单内容
            Db::name('work_reply')->insert([
                'content'=>input('post.content'),
                'work_id'=>input('post.id'),
                'type'=>1,
                'pid'=>$work['id'],
                'time'=>time(),
            ]);

            //更改工单处理状态
            Db::name('shop_work')->where(['id'=>input('post.id'),'shop_id'=>$shopId])->update(['status'=>1]);

            Db::commit();
            datamsg(200, '成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '失败');
        }
    }
}