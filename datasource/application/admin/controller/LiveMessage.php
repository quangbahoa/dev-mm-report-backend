<?php
namespace app\admin\controller;

use think\Db;
use app\admin\controller\Common;

class LiveMessage extends Common{
    public function lst(){
        $limit = input('param.limit/d', 7);
        $keyword = input('param.keyword');
        $where=[];
        if ($keyword) {
            $where['message'] = ['like', "%{$keyword}%"];
        }
        $list = Db::name('live_message')
            ->where($where)
            ->order('id DESC')
            ->paginate($limit)
            ->each(function ($item){
                return $item;
            });
        $page = $list->render();
        $this->assign([
            'list'=>$list,
            'page'=>$page
        ]);
        return $this->fetch();
    }

    public function add(){
        if (request()->isAjax()) {
            $admin_id = session('admin_id');
            $data = input('post.');
            $data['addtime'] = time();
            $data['status'] = 1;
            $add = Db::name('live_message')->insertGetId($data);
            if($add){
                ys_admin_logs('新增弹幕','live_message',$add);
                datamsg(1,'新增成功');
            }else{
                datamsg(0,'新增失败');
            }
        } else {
            return $this->fetch();
        }
    }

    public function edit()
    {
        if (request()->isAjax()) {
            if (input('id')) {
                $admin_id = session('admin_id');
                $data = input('post.');
                $edit = Db::name('live_message')->where('id',input('id'))->update($data);

                if($edit !== false){
                    ys_admin_logs('编辑弹幕','live_message',$data['id']);
                    datamsg(1, '编辑成功');
                }else{
                    datamsg(0, '编辑失败');
                }
            } else {
                datamsg(0, '缺少参数');
            }

        } else {
            if (input('id')) {
                $id = input('id');
                $live_message = Db::name('live_message')->where('id',$id)->find();
                if ($live_message) {
                    $this->assign('live_message', $live_message);
                    $this->assign('id', $id);
                    return $this->fetch();
                } else {
                    $this->error('找不到相关信息');
                }
            } else {
                $this->error('缺少参数');
            }
        }
    }

    public function delete(){
        $id = input('id');
        if(empty($id)){
            datamsg(0,'缺少id参数');
        }
        $res = Db::name('live_message')->where('id',$id)->delete();
        if($res){
            datamsg(1,'删除成功');
        }else{
            datamsg(0,'删除失败');
        }
    }



}
?>