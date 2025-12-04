<?php

namespace app\supplierapi\controller;

use app\Service\BankCardService;
use app\Service\LockService;
use think\Db;

class Bank extends Common{

    //我的银行卡列表
    public function lst(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        $list = Db::name('user_bankcard')
            ->field('id,name,card_number,bank_name')
            ->where('uid',$uid)
            ->select();

        datamsg(200,'成功',$list);
    }

    //添加/编辑银行卡
    public function edit(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }
        $lock_key = 'bank:edit:'.$uid;
        LockService::checkLock($lock_key, 10);
        if (!input('post.name') || !input('post.card_number') || !input('post.bank_name')){
            datamsg(400,'缺少参数');
        }
        $bank = Db::name('bank')->where('title',input('post.bank_name'))->find();
        if (empty($bank)){
            datamsg(400,'信息错误');
        }
        $card_number=trim(input('post.card_number'));

        $result = BankCardService::checkCardNumber($card_number, $bank);
        if ($result !== true){
            return json(['status'=>0,'mess'=>$result]);
        }
        if(!is_numeric($card_number)){
            datamsg(400,'银行卡号格式错误');
        }

        $data = [
            'uid'=>$uid,
            'name'=>input('post.name'),
            'card_number'=>$card_number,
            'bank_name'=>input('post.bank_name'),
            'bank_id'=>$bank['id'],
        ];

        $id = input('post.id');
        if (empty($id)){
            Db::name('user_bankcard')->insert($data);
        }else{
            Db::name('user_bankcard')->where('id',$id)->update($data);
        }

        datamsg(200,'成功');
    }

    //解除绑定
    public function delete(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (!input('post.id')){
            datamsg(400,'缺少参数');
        }
        Db::name('user_bankcard')->where(['id'=>input('post.id'),'uid'=>$uid])->delete();
        datamsg(200,'成功');
    }

    //可选银行列表
    public function bank(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {// 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }

        $list = BankCardService::getBankList(BankCardService::CLIENT_BBCB);
        datamsg(200,'成功',$list);
    }
}
