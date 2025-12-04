<?php
namespace app\supplieradmin\controller;
use think\Db;

class SupplierContent extends Common{
    
    public function info(){
        if(request()->isPost()){
            $shop_id = session('suppliersh_id');
            if(input('post.content')){
                $infos = Db::name('supplier_content')->where('supplier_id',$shop_id)->find();
                if($infos){
                    $count = Db::name('supplier_content')->where('id',$infos['id'])->update(array('content'=>input('post.content')));
                    if($count !== false){
                        $value = array('status'=>1,'mess'=>'保存成功');
                    }else{
                        $value = array('status'=>0,'mess'=>'保存失败');
                    }
                }else{
                    $lastId = Db::name('supplier_content')->insert(array('content'=>input('post.content'),'supplier_id'=>$shop_id));
                    if($lastId){
                        $value = array('status'=>1,'mess'=>'保存成功');
                    }else{
                        $value = array('status'=>0,'mess'=>'保存失败');
                    }
                }
            }else{
                $value = array('status'=>0,'mess'=>'商家详情介绍不能为空');
            }
            return $value;
        }else{
            $shop_id = session('suppliersh_id');
            $infos = Db::name('supplier_content')->where('supplier_id',$shop_id)->find();
            $this->assign('infos',$infos);
            return $this->fetch();
        }
    }
}