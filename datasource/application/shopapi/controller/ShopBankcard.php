<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;

class ShopBankcard extends Common{

    //获取银行卡信息详情
    public function getShopBankCardInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $cards = Db::name('shop_bankcard')->where('shop_id',$shopId)->find();
        if(empty($cards)){
            $cards['id'] = 0;
            $cards['name'] = "";
            $cards['telephone'] = "";
            $cards['card_number'] = "";
            $cards['bank_name'] = "";
            $cards['province'] = "";
            $cards['city'] = "";
            $cards['area'] = "";
            $cards['branch_name'] = "";
            $cards['shop_id'] = $shopId;
            $cards['usdt_trc20'] = "";
            $cards['usdt_erc20'] = "";
            $cards['eth'] = "";
        }
        datamsg(200, '获取店铺银行卡信息详情成功',$cards);
    }

    //新增、修改银行卡信息详情
    public function setShopBankCardInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }


        $data = input('post.shop_bank_card_info');
        $data = json_decode($data,true);
        $data['shop_id'] = $shopId;
        $result = $this->validate($data,'ShopBankcard');
        if(true !== $result){
            datamsg(400, $result);
        }
        $cards = Db::name('shop_bankcard')->where('shop_id',$shopId)->find();
        if($cards){
            // 启动事务
            Db::startTrans();
            try{
                $count = Db::name('shop_bankcard')->update(array(
                    'name'=>$data['name'],
                    'telephone'=>$data['telephone'],
                    'card_number'=>$data['card_number'],
                    'bank_name'=>$data['bank_name'],
                    'branch_name'=>$data['branch_name'],
                    'usdt_trc20'=>$data['usdt_trc20'],
                    'usdt_erc20'=>$data['usdt_erc20'],
                    'eth'=>$data['eth'],
                    'shop_id'=>$data['shop_id'],
                    'id'=>$cards['id']
                ));
                // 提交事务
                Db::commit();
                datamsg(200, '修改银行卡信息成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(400, '修改银行卡信息失败');
            }

        }else{
            // 启动事务
            Db::startTrans();
            try{
                $lastId = Db::name('shop_bankcard')->insert(array(
                    'name'=>$data['name'],
                    'telephone'=>$data['telephone'],
                    'card_number'=>$data['card_number'],
                    'bank_name'=>$data['bank_name'],
                    'branch_name'=>$data['branch_name'],
                    'usdt_trc20'=>$data['usdt_trc20'],
                    'usdt_erc20'=>$data['usdt_erc20'],
                    'eth'=>$data['eth'],
                    'shop_id'=>$data['shop_id']
                ));
                // 提交事务
                Db::commit();
                datamsg(200, '新增银行卡信息成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(400, '新增银行卡信息失败');
            }

        }


    }
}