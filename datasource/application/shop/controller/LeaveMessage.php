<?php
namespace app\shop\controller;

use think\Db;

class LeaveMessage extends Common{

    public function lst(){
        $shop_id = session('shopsh_id');

        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3))){
            $filter = 1;
        }

        $where['a.shop_id'] = $shop_id;
        switch ($filter){
            case 2:
                $where['a.reply'] = ['neq',''];
                break;
            case 3:
                $where['a.reply'] = ['eq',''];
                break;
        }

        $list = Db::name('leave_message')->alias('a')
            ->join('member b','a.user_id=b.id')
            ->field('a.*,b.user_name')
            ->where($where)
            ->order('a.id','DESC')
            ->paginate(10)
            ->each(function ($v){
                $v['add_time'] = date('Y-m-d',$v['add_time']);
                $v['reply_time'] = $v['reply_time'] > 0 ? date('Y-m-d',$v['reply_time']) : '';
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
        $this->assign('filter',$filter);
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //回复留言
    public function edit(){
        if(request()->isAjax()){
            if(input('post.id')){
                $reply = input('post.reply');
                if (empty($reply)){
                    return json(['status'=>0,'mess'=>'回复不能为空']);
                }
                Db::name('leave_message')->where('id',input('post.id'))->update([
                    'reply'=>$reply,
                    'reply_time'=>time(),
                ]);

                return json(['status'=>1,'mess'=>'成功']);
            }else{
                return json(['status'=>0,'mess'=>'缺少参数，编辑失败']);
            }
        }else{
            if(input('id')){
                $info = Db::name('leave_message')->alias('a')
                    ->join('member b','a.user_id=b.id')
                    ->field('a.*,b.user_name')
                    ->find(input('id'));
                if($info){
                    $this->assign('info', $info);
                    return $this->fetch();
                }else{
                    $this->error('找不到相关信息');
                }
            }else{
                $this->error('缺少参数');
            }
        }
    }
}