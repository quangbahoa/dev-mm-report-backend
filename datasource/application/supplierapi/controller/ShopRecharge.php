<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use think\Db;

class ShopRecharge extends Common{

    public function getShopRechargeList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }
        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;

        $list = Db::name('shop_recharge')->where('shop_id',$supplierId)->order('create_time desc')->limit($offset,$perpage)->select();
        foreach ($list as $k => $v){
            $list[$k]['source_pic'] = url_format($v['source_pic'],$webconfig['weburl']);
        }
        datamsg(200, '获取商家充值列表成功',$list);
    }

    //获取平台账号信息
    public function getPtAccountInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $info  = db('pt_account')->where('id',1)->find();
        datamsg(200, '获取平台账号信息成功',$info);
    }

    //店铺账户充值
    public function shopAccountRecharge(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $data = input('post.');

        $result = $this->validate($data,'ShopRecharge');
        if(true !== $result){
            datamsg(400, $result);
        }
        $newData['source_pic'] = $data['source_pic'];
        $newData['remarks'] = $data['remarks'];
        $newData['price'] = $data['price'];
        $newData['checked'] = 0;
        $newData['shop_id'] = $supplierId;
        $newData['create_time'] = time();
        // 启动事务
        Db::startTrans();
        try{
            db('shop_recharge')->insertGetId($newData);
            // 提交事务
            Db::commit();
            datamsg(200, '充值成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '充值失败');
        }
    }

}
