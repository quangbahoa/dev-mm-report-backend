<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;

class ShopContent extends Common{

    //获取商家详情信息
    public function getShopsContentInfo(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){ // 400返回错误描述
            datamsg(400,$tokenRes['mess']);
        }else{ // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $shopId = $tokenRes['shop_id'];
        }

        $infos = Db::name('shop_content')->where('shop_id',$shopId)->find();

        datamsg(200, '获取商家详情信息成功', $infos);
    }

    //设置商家详情信息
    public function setShopsContentInfo(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){ // 400返回错误描述
            datamsg(400,$tokenRes['mess']);
        }else{ // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $shopId = $tokenRes['shop_id'];
        }
        $content =  input('post.content');
        if(!$content) {
            datamsg(400,'商家详情介绍不能为空');
        }
        $content = json_decode(html_entity_decode($content),true);
        $infos = Db::name('shop_content')->where('shop_id',$shopId)->find();
        if($infos) {
            // 启动事务
            Db::startTrans();
            try{
                $count = Db::name('shop_content')->where('id', $infos['id'])->update(array('content' => $content['html']));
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
                $lastId = Db::name('shop_content')->insert(array('content'=>$content['html'],'shop_id'=>$shopId));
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

    public function accountManager()
    {
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){ // 400返回错误描述
            datamsg(400,$tokenRes['mess']);
        }
        $shop_id = $tokenRes['shop_id'];
        $shop = Db::name('shops')->where('id',$shop_id)->find();
        if ($shop['admin_id'] == 0){
            return api_return();
        }
        $manager = Db::name('admin')->where('id', $shop['admin_id'])->field('real_name,phone,email')->find();
        return api_return($manager);
    }
}