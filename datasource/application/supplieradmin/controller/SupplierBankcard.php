<?php
namespace app\supplieradmin\controller;
use think\Db;

class SupplierBankcard extends Common{
    
    public function info(){
        if(request()->isPost()){
            $supplier_id = session('suppliersh_id');
            $data = input('post.');
            $data['supplier_id'] = $supplier_id;
            $result = $this->validate($data,'SupplierBankcard');
            if(true !== $result){
                $value = array('status'=>0,'mess'=>$result);
            }else{
                $cards = Db::name('supplier_bankcard')->where('supplier_id',$supplier_id)->find();
                if($cards){
                    $count = Db::name('supplier_bankcard')->update(array(
                        'name'=>$data['name'],
                        'telephone'=>$data['telephone'],
                        'card_number'=>$data['card_number'],
                        'bank_name'=>$data['bank_name'],
                        'usdt_trc20'=>$data['usdt_trc20'],
                        'usdt_erc20'=>$data['usdt_erc20'],
                        'eth'=>$data['eth'],
                        'supplier_id'=>$data['supplier_id'],
                        'id'=>$cards['id']
                    ));
                    if($count !== false){
                        $value = array('status'=>1,'mess'=>'保存成功');
                    }else{
                        $value = array('status'=>0,'mess'=>'保存失败');
                    }
                }else{
                    $lastId = Db::name('supplier_bankcard')->insert(array(
                        'name'=>$data['name'],
                        'telephone'=>$data['telephone'],
                        'card_number'=>$data['card_number'],
                        'bank_name'=>$data['bank_name'],
                        'usdt_trc20'=>$data['usdt_trc20'],
                        'usdt_erc20'=>$data['usdt_erc20'],
                        'eth'=>$data['eth'],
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
            $cards = Db::name('supplier_bankcard')->where('supplier_id',$supplier_id)->find();
            $this->assign('cards',$cards);
            return $this->fetch();
        }
    }
    
}