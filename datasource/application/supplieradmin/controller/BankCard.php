<?php
namespace app\supplieradmin\controller;

use think\Db;

class BankCard extends Common{

    public function info(){
        if(request()->isPost()){
            $data = input('post.');
            $bank = Db::name('admin_bankcard')->where('type',1)->find();
            if (empty($bank)){
                Db::name('admin_bankcard')->insert([
                    'name'=>$data['name'],
                    'card_number'=>$data['card_number'],
                    'bank_name'=>$data['bank_name'],
                    'type'=>1,
                ]);
            }else{
                Db::name('admin_bankcard')->where('id',$bank['id'])->update([
                    'name'=>$data['name'],
                    'card_number'=>$data['card_number'],
                    'bank_name'=>$data['bank_name'],
                ]);
            }
            return json(['status'=>1,'mess'=>'保存成功']);
        }else{
            $cards = Db::name('admin_bankcard')->where('type',1)->find();
            $this->assign('cards',$cards);
            return $this->fetch();
        }
    }

}
