<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;

class ShopShdz extends Common{
    //获取店铺售后地址
    public function getShopShdzInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $shopId = $tokenRes['shop_id'];
        }
        $dizhis = Db::name('shop_shdz')->where('shop_id',$shopId)->find();
        datamsg(200, '获取店铺售后地址信息成功',$dizhis);
    }

    //设置店铺售后地址
    public function setShopShdzInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $shopId = $tokenRes['shop_id'];
        }

        $data = input('post.');
        $data = json_decode($data['shop_shdz'],true);
        $data['shop_id'] = $shopId;
        $result = $this->validate($data,'ShopShdz');
        if(true !== $result){
            datamsg(400, $result);
        }

        $dizhis = Db::name('shop_shdz')->where('shop_id',$shopId)->find();
        if($dizhis){
            // 启动事务
            Db::startTrans();
            try{
                $count = Db::name('shop_shdz')->update(array(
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
                datamsg(400, '修改售后地址失败');
            }

        }else{
            // 启动事务
            Db::startTrans();
            try{
                $lastId = Db::name('shop_shdz')->insert(array(
                    'name'=>$data['name'],
                    'telephone'=>$data['telephone'],
                    'province'=>$data['province'],
                    'city'=>$data['city'],
                    'area'=>$data['area'],
                    'address'=>$data['address'],
                    'shop_id'=>$data['shop_id']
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