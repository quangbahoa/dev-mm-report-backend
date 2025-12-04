<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use think\Db;

class SupplierBankcard extends Common{

    //获取银行卡信息详情
    public function getSupplierBankCardInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
        }

        $cards = Db::name('supplier_bankcard')->where('supplier_id',$supplierId)->find();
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
            $cards['shop_id'] = $supplierId;
            $cards['usdt_trc20'] = "";
            $cards['usdt_erc20'] = "";
            $cards['eth'] = "";
        }
        datamsg(200, '获取店铺银行卡信息详情成功',$cards);
    }

    //新增、修改银行卡信息详情
    public function setSupplierBankCardInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
        }


        $data = htmlspecialchars_decode(input('post.shop_bank_card_info'));
        $data = json_decode($data,true);
        $data['supplier_id'] = $supplierId;
        $result = $this->validate($data,'SupplierBankcard');
        if(true !== $result){
            datamsg(400, $result);
        }
        $cards = Db::name('supplier_bankcard')->where('supplier_id',$supplierId)->find();
        if($cards){
            // 启动事务
            Db::startTrans();
            try{
                $count = Db::name('supplier_bankcard')->update(array(
                    'name'=>$data['name'],
                    'telephone'=>$data['telephone'],
                    'card_number'=>$data['card_number'],
                    'bank_name'=>$data['bank_name'],
                    'branch_name'=>$data['branch_name'],
                    'usdt_trc20'=>$data['usdt_trc20'],
                    'usdt_erc20'=>$data['usdt_erc20'],
                    'eth'=>$data['eth'],
                    'supplier_id'=>$data['supplier_id'],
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
                $lastId = Db::name('supplier_bankcard')->insert(array(
                    'name'=>$data['name'],
                    'telephone'=>$data['telephone'],
                    'card_number'=>$data['card_number'],
                    'bank_name'=>$data['bank_name'],
                    'branch_name'=>$data['branch_name'],
                    'usdt_trc20'=>$data['usdt_trc20'],
                    'usdt_erc20'=>$data['usdt_erc20'],
                    'eth'=>$data['eth'],
                    'supplier_id'=>$data['supplier_id']
                ));
                // 提交事务
                Db::commit();
                datamsg(200, '新增银行卡信息成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                dump($e->getMessage());die;
                datamsg(400, '新增银行卡信息失败1');
            }

        }


    }
}