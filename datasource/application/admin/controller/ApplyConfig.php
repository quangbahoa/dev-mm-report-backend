<?php
namespace app\admin\controller;

use think\Db;
use app\admin\model\Sertion as SertionMx;

class ApplyConfig extends Common{
    
    public function lst(){
        $list = Db::name('apply_config')->select();
        $this->assign('list',$list);// 赋值数据集
        return $this->fetch();
    }

    //修改状态
    public function gaibian(){
        $id = input('post.id');
        $name = input('post.name');
        $value = input('post.value');
        $data[$name] = $value;
        $data['id'] = $id;
        $count = Db::name('apply_config')->where('id',$id)->update($data);
        if($count > 0){
            if($value == 1){
                ys_admin_logs('开启入驻保证金配置项','sertion',$id);
            }elseif($value == 0){
                ys_admin_logs('关闭入驻保证金配置项','sertion',$id);
            }
            $result = 1;
        }else{
            $result = 0;
        }
        return $result;
    }
    
    public function add(){
        if(request()->isAjax()){
            $data = input('post.');
            $id = Db::name('apply_config')->insertGetId([
                'title'=>$data['title'],
                'amount'=>$data['amount'],
                'account'=>$data['account'] ? $data['account'] : '',
                'bank'=>$data['bank'] ? $data['bank'] : '',
                'name'=>$data['name'] ? $data['name'] : '',
                'remarks'=>$data['remarks'] ? $data['remarks'] : '',
            ]);
            if($id){
                ys_admin_logs('新增入驻保证金配置项','sertion',$id);
                $value = array('status'=>1,'mess'=>'增加成功');
            }else{
                $value = array('status'=>0,'mess'=>'增加失败');
            }
            return json($value);
        }else{
            return $this->fetch();
        }
    }
    
    public function edit(){
        if(request()->isAjax()){
            $data = input('post.');
            Db::name('apply_config')->where('id',$data['id'])->update([
                'title'=>$data['title'],
                'amount'=>$data['amount'],
                'account'=>$data['account'] ? $data['account'] : '',
                'bank'=>$data['bank'] ? $data['bank'] : '',
                'name'=>$data['name'] ? $data['name'] : '',
                'remarks'=>$data['remarks'] ? $data['remarks'] : '',
            ]);
            ys_admin_logs('编辑入驻保证金配置项','sertion',$data['id']);
            $value = array('status'=>1,'mess'=>'编辑成功');
            return json($value);
        }else{
            $info = Db::name('apply_config')->find(input('id'));
            $this->assign('info', $info);
            return $this->fetch();
        }
    }
    
    public function delete(){
        if(input('id') && !is_array(input('id'))){
            $id = input('id');
            $re = Db::name('apply_config')->where('id',$id)->delete();
            if($re > 0){
                ys_admin_logs('删除入驻保证金配置项','sertion',$id);
                $value = array('status'=>1,'mess'=>'删除成功');
            }else{
                $value = array('status'=>0,'mess'=>'编辑失败');
            }
        }else{
            $value = array('status'=>0,'mess'=>'请选择删除项');
        }
        return json($value);
    }
}
