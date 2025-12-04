<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use think\Db;

class SupplierShdz extends Common{
    //获取店铺售后地址
    public function getSupplierShdzInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $supplierId = $tokenRes['supplier_id'];
        }
        $dizhis = Db::name('supplier_shdz')->where('supplier_id',$supplierId)->find();
        datamsg(200, '获取店铺售后地址信息成功',$dizhis);
    }

    //设置店铺售后地址
    public function setSupplierShdzInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $supplierId = $tokenRes['supplier_id'];
        }

        $data = htmlspecialchars_decode(input('post.shop_shdz'));
        $data = json_decode($data,true);
        $data['supplier_id'] = $supplierId;
        $result = $this->validate($data,'SupplierShdz');
        if(true !== $result){
            datamsg(400, $result);
        }

        $dizhis = Db::name('supplier_shdz')->where('supplier_id',$supplierId)->find();
        if($dizhis){
            // 启动事务
            Db::startTrans();
            try{
                $count = Db::name('supplier_shdz')->update(array(
                    'name'=>$data['name'],
                    'telephone'=>$data['telephone'],
                    'province'=>$data['province'],
                    'city'=>$data['city'],
                    'area'=>$data['area'],
                    'address'=>$data['address'],
                    'id'=>$dizhis['id']
                ));
                // 提交事务
                Db::commit();
                datamsg(200, '修改售后地址成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(400, '修改售后地址失败1');
            }

        }else{
            // 启动事务
            Db::startTrans();
            try{
                $lastId = Db::name('supplier_shdz')->insert(array(
                    'name'=>$data['name'],
                    'telephone'=>$data['telephone'],
                    'province'=>$data['province'],
                    'city'=>$data['city'],
                    'area'=>$data['area'],
                    'address'=>$data['address'],
                    'supplier_id'=>$data['supplier_id']
                ));
                // 提交事务
                Db::commit();
                datamsg(200, '新增售后地址成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(400, '新增售后地址失败');
            }
        }
    }


}