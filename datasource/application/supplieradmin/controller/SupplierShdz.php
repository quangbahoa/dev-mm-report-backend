<?php
namespace app\supplieradmin\controller;
use think\Db;

class SupplierShdz extends Common{
    
    public function info(){
        if(request()->isPost()){
            $supplier_id = session('suppliersh_id');
            $data = input('post.');
            $data['supplier_id'] = $supplier_id;
            $result = $this->validate($data,'SupplierShdz');
            if(true !== $result){
                $value = array('status'=>0,'mess'=>$result);
            }else{
                $dizhis = Db::name('supplier_shdz')->where('supplier_id',$supplier_id)->find();
                if($dizhis){
                    $count = Db::name('supplier_shdz')->update(array(
                        'name'=>$data['name'],
                        'telephone'=>$data['telephone'],
                        'province'=>$data['province'],
                        'city'=>$data['city'],
                        'area'=>$data['area'],
                        'address'=>$data['address'],
                        'id'=>$dizhis['id']
                    ));
                    if($count !== false){
                        $value = array('status'=>1,'mess'=>'保存成功');
                    }else{
                        $value = array('status'=>0,'mess'=>'保存失败');
                    }
                }else{
                    $lastId = Db::name('supplier_shdz')->insert(array(
                        'name'=>$data['name'],
                        'telephone'=>$data['telephone'],
                        'province'=>$data['province'],
                        'city'=>$data['city'],
                        'area'=>$data['area'],
                        'address'=>$data['address'],
                        'supplier_id'=>$data['supplier_id']
                    ));
                    if($lastId){
                        $value = array('status'=>1,'mess'=>'保存成功');
                    }else{
                        $value = array('status'=>0,'mess'=>'保存失败');
                    }
                }
            }
            return json($value);
        }else{
            $supplier_id = session('suppliersh_id');
            $dizhis = Db::name('supplier_shdz')->where('supplier_id',$supplier_id)->find();
            $this->assign('dizhis',$dizhis);
            return $this->fetch();
        }
    }
}