<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;

class LiveCommissionConfig extends Common{

    public function getCommissionConfig(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $liveCommisionConfigs = Db::name('LiveCommisionConfig')->where('shop_id',$shopId)->find();
        if(!$liveCommisionConfigs){
            $insertData['shop_id'] = $shopId;
            $insertData['gift_commision_rate'] = 0;
            $insertData['goods_commision_rate'] = 0;
            $insertData['create_time'] = time();
            Db::name('LiveCommisionConfig')->insert($insertData);
            $liveCommisionConfigs = Db::name('LiveCommisionConfig')->where('shop_id',$shopId)->find();
        }

        datamsg(200,'获取佣金配置信息成功',$liveCommisionConfigs);

    }
    public function editCommissionConfig(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $data = input('post.');
        if($data['gift_commision_rate'] < 0 || $data['gift_commision_rate'] > 100){
            datamsg(400,'比例为1~100的数字');
        }
        if($data['goods_commision_rate'] < 0 || $data['goods_commision_rate'] > 100){
            datamsg(400,'比例为1~100的数字');
        }
        $liveCommisionConfigId = Db::name('live_commision_config')
                                   ->where('id',$data['id'])
                                   ->where('shop_id',$shopId)
                                   ->find();
        if($liveCommisionConfigId){
            $count = db('live_commision_config')->strict(false)->update($data);
            if($count !== false){
                ys_admin_logs('编辑直播分成配置','LiveCommisionConfig',$data['id']);
                datamsg(200,'修改成功');
            }else{
                datamsg(400,'修改失败');
            }
        }else{
            datamsg(400,'找不到相关信息');
        }
    }

    //礼物打赏记录
    public function getGiftGiveList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $page = input('post.page');
        $where['a.shop_id'] = $shopId;
        $list = db('live_gift_give a')
            ->join('shops b','a.shop_id = b.id')
            ->join('live_gift c','a.gid = c.id','left')
            ->join('member d','a.uid = d.id','left')
            ->join('member e','a.anchor_user_id = e.id','left')
            ->field('a.*,b.shop_name,c.name,c.pic,d.user_name,d.headimgurl,d.phone,e.user_name anchor_user_name')
            ->where($where)
            ->order('a.createtime desc')
            ->page($page,20)
            ->select();
        datamsg(200,'获取礼物打赏记录',$list);
    }
}