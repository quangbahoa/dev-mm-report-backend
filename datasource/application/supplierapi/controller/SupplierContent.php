<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use think\Db;

class SupplierContent extends Common{

    //获取商家详情信息
    public function getSupplierContentInfo(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){ // 400返回错误描述
            datamsg(400,$tokenRes['mess']);
        }else{ // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }

        $infos = Db::name('supplier_content')->where('supplier_id',$supplierId)->find();

        datamsg(200, '获取商家详情信息成功', $infos);
    }

    //设置商家详情信息
    public function setSupplierContentInfo(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){ // 400返回错误描述
            datamsg(400,$tokenRes['mess']);
        }else{ // 成功则返回$userId
            $supplierId = $tokenRes['supplier_id'];
        }

        if(!input('post.content')) {
            datamsg(400,'商家详情介绍不能为空');
        }
        $infos = Db::name('supplier_content')->where('supplier_id',$supplierId)->find();
        if($infos) {
            // 启动事务
            Db::startTrans();
            try{
                $count = Db::name('supplier_content')->where('id', $infos['id'])->update(array('content' => input('post.content')));
                // 提交事务
                Db::commit();
                datamsg(200, '设置商家详情信息成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(400, '设置商家详情信息失败');
            }
        }else{
            // 启动事务
            Db::startTrans();
            try{
                $lastId = Db::name('supplier_content')->insert(array('content'=>input('post.content'),'supplier_id'=>$supplierId));
                // 提交事务
                Db::commit();
                datamsg(200,'设置商家详情信息成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(400,'设置商家详情信息失败');
            }
        }
    }
}