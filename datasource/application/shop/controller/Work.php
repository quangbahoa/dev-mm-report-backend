<?php

namespace app\shop\controller;

use think\Db;

class Work extends Common{

    public function lst()
    {
        $shop_id = session('shopsh_id');

        $filter  = input('filter/d', 10, fn($val) => in_array($val, [1, 2]) ? (int) $val : 10);
        $keyword = input('keyword/s', '', fn($val) => trim($val));

        $where = [];
        if ($filter !== 10) {
            $where['status'] = ['=', $filter];
        }

        if ($keyword !== '') {
            $where['number'] = ['like', "%$keyword%"];
        }

        $list = Db::name('shop_work')
            ->field('id,number,status,time')
            ->where('shop_id', $shop_id)
            ->where($where)
            ->order('time', 'desc')
            ->paginate(25, false, ['query' => request()->param()]);

        $this->assign([
            'list'    => $list,
            'page'    => $list->render(),
            'pnum'    => input('page/d', 1),
            'filter'  => $filter,
        ]);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch();

    }

    public function add(){
        if(request()->isPost()){
            $shop_id = session('shopsh_id');

            $number = date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
            if (mb_strlen(input('post.content')) > 200) {
                return json(['status'=>0,'mess'=>'字符已超出上限（200个字符），请修改后再提交']);
            }
            // 启动事务
            Db::startTrans();
            try {
                //添加工单
                $id = Db::name('shop_work')->insertGetId([
                    'number'=>$number,
                    'shop_id'=>$shop_id,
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
                $value = array('status'=>1,'mess'=>'新增成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                $value = array('status'=>0,'mess'=>'新增失败');
            }

            return json($value);
        }else{
            return $this->fetch();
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
        if (mb_strlen($content) > 200) {
            return json(['status'=>0,'mess'=>'字符已超出上限（200个字符），请修改后再提交']);
        }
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
                'type'=>1,
                'pid'=>$work['id'],
                'time'=>time(),
            ]);

            //更改工单处理状态
            Db::name('shop_work')->where('id',$id)->update(['status'=>1]);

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

    //公告通知
    public function notice(){
        $shop_id = session('shopsh_id');

        $list = Db::name('notification')
            ->whereIn('shop_id',[0,$shop_id])
            ->order('create_time','desc')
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
        ));
        if(request()->isAjax()){
            return $this->fetch('work/notice/ajaxpage');
        }else{
            return $this->fetch('work/notice/lst');
        }
    }

    //公告详情
    public function notice_detail(){
        $info = Db::name('notification')->where('id',input('id'))->find();
        $content = $info['content'];
        $this->assign('info',$info);
        $this->assign('content',$content);
        return $this->fetch('work/notice/info');
    }
}