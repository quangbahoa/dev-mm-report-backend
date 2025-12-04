<?php
namespace app\shop\controller;
use app\Service\BankCardService;
use app\shop\controller\Common;
use think\Db;

class ShopBankcard extends Common{

    public function info(){
        if(request()->isPost()){
            $shop_id = session('shopsh_id');
            $data = input('post.');
            $data['shop_id'] = $shop_id;
            $result = $this->validate($data,'ShopBankcard');
            if(true !== $result){
                $value = array('status'=>0,'mess'=>$result);
            }else{
                $paypwd = Db::name('shop_admin')->where('id', session('shopadmin_id'))->value('paypwd');
                if (empty($paypwd)) {
                    return json(['status' => 0, 'mess' => lang('您还未设置支付密码')]);
                }
                if(empty($data['paypwd'])){
                    return json(['status' => 0, 'mess' => lang('支付密码不能为空')]);
                }
                if(md5(md5($data['paypwd']))!=$paypwd){
                    return json(['status' => 0, 'mess' => lang('支付密码错误')]);
                }

                $cards = Db::name('shop_bankcard')->where('shop_id',$shop_id)->find();

                $bank = Db::name('bank')->where('title',input('post.bank_name'))->find();
                if (empty($bank)){
                    return json(['status'=>0,'mess'=>'找不到相关信息']);
                }
                $result = BankCardService::checkCardNumber(input('post.card_number'), $bank);
                if ($result !== true){
                    return json(['status'=>0,'mess'=>$result]);
                }
                $is_set = Db::name('shop_bankcard')
                    ->where(['shop_id'=>$shop_id,'card_number'=>input('post.card_number'),'bank_name'=>$data['bank_name']])
                    ->find();
                if ($is_set){
                    return json(['status'=>0,'mess'=>'已添加']);
                }

                if($cards){
                    $count = Db::name('shop_bankcard')->update(array(
                        'name'=>$data['name'],
                        'telephone'=>$data['telephone'],
                        'card_number'=>$data['card_number'],
                        'bank_name'=>$data['bank_name'],
                        'shop_id'=>$data['shop_id'],
                        'id'=>$cards['id'],
                        'country_code'=>$data['country_code'],
                        'bank_id'=>$bank['id'],
                    ));
                    if($count !== false){
                        $value = array('status'=>1,'mess'=>'保存成功');
                    }else{
                        $value = array('status'=>0,'mess'=>'保存失败');
                    }
                }else{
                    $lastId = Db::name('shop_bankcard')->insert(array(
                        'name'=>$data['name'],
                        'telephone'=>$data['telephone'],
                        'card_number'=>$data['card_number'],
                        'bank_name'=>$data['bank_name'],
                        'shop_id'=>$data['shop_id'],
                        'country_code'=>$data['country_code'],
                        'bank_id'=>$bank['id'],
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
            $shop_id = session('shopsh_id');
            $cards = Db::name('shop_bankcard')->where('shop_id',$shop_id)->find();
            $country = Db::name("country")->where(['checked'=>1])->field("country_cname,country_code")->select();
            $bank = BankCardService::getBankList(BankCardService::CLIENT_SELLER);

            //持卡人姓名和入驻申请的姓名一致，且不能修改
            $apply_info = Db::name('apply_info')->where('shop_id',$shop_id)->find();
            $name = empty($apply_info['contacts']) ? $apply_info['faren_name'] : $apply_info['contacts'];
            $this->assign('bank',$bank);
            $this->assign('name',$name);
            $this->assign('cards',$cards);
            $this->assign("country",$country);
            return $this->fetch();
        }
    }

}
