<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;

class Shoplevel extends Common{
    /**
     * 获取配置的等级信息
     */
    public function getShoplevel(){
        $shoplevelConfig = Db::name("plugin_shoplevel_config")->select();
        foreach ($shoplevelConfig as $key=>$value){
            if($value['type'] == 5){
                $shoplevelConfig[$key]["value"] = url_format($value['value'],$this->webconfig['weburl']);
            }
        }
        $shoplevelList = Db::name("plugin_shoplevel")->field("level_id as value,level_name as label")->select();
        $result['config'] = $shoplevelConfig;
        $result['shoplevel'] = $shoplevelList;
        datamsg(200, '获取成功',set_lang($result));
    }

    /**
     * 获取配置的等级信息
     */
    public function getShoplevelAll(){
        $shoplevelList = Db::name("plugin_shoplevel")->select();
        datamsg(200, '获取成功',$shoplevelList);
    }


    /**
     * 根据等级信息获取等级
     */
    public function shoplevelName(){
        $params = input();
        $shoplevel = Db::name("plugin_shoplevel")->where("id",$params['id'])->find();
        datamsg(200, '获取成功',$shoplevel);
    }


    //获取优惠券列表
    public function getShoplevelSubmitcheck(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_id = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $params = input();
        if(!isset($params['shoplevel_id']) || empty($params['shoplevel_id'])){
            datamsg(400, "请选择充值等级");
        }
        if(!isset($params['voucher_img']) || empty($params['voucher_img'])){
            datamsg(400, "请上传支付凭证");
        }
        $shoplevel = Db::name("plugin_shoplevel")->where("id",$params['shoplevel_id'])->find();
        if(empty($shoplevel)){
            datamsg(400, "没有找到等级信息");
        }
        $is_shoplevel_user = Db::name("plugin_shoplevel_user")->where(["shop_id"=>$shop_id,"admin_check"=>1])->count();
        if($is_shoplevel_user){
            datamsg(400, "您已经申请等级了，等待后台管理员审核");
        }
        $member_user_id = Db::name("member")->where("shop_id",$shop_id)->value("id");
        $user_id = $member_user_id ? $member_user_id : 0;

        $user_shoplevel_has = Db::name("plugin_shoplevel_user")->where(["shop_id"=>$shop_id,"shoplevel_id"=>$params['shoplevel_id']])->find();
        if($user_shoplevel_has['status'] == 1){
            datamsg(400, "您已经升级过当前等级");
        }
        if($user_shoplevel_has){
            $user_shoplevel_has['user_id'] = $user_id;
            $user_shoplevel_has['shop_id'] = $shop_id;
            $user_shoplevel_has['level_name'] = $shoplevel['level_name'];
            $user_shoplevel_has['status'] = 0;
            $user_shoplevel_has['updated_at'] = time();
            $user_shoplevel_has['voucher_img'] = $params['voucher_img'];
            $user_shoplevel_has['bond'] = $shoplevel['bond'];
            $user_shoplevel_has['rate'] = $shoplevel['rate'];
            $user_shoplevel_has['admin_check'] = 1;
            $result = Db::name("plugin_shoplevel_user")->update($user_shoplevel_has);
        }else{
            $data['shoplevel_id'] = $params['shoplevel_id'];
            $data['user_id'] = $user_id;
            $data['shop_id'] = $shop_id;
            $data['level_name'] = $shoplevel['level_name'];
            $data['status'] = 0;
            $data['created_at'] = time();
            $data['updated_at'] = time();
            $data['voucher_img'] = $params['voucher_img'];
            $data['bond'] = $shoplevel['bond'];
            $data['rate'] = $shoplevel['rate'];
            $data['admin_check'] = 1;
            $result = Db::name("plugin_shoplevel_user")->insertGetId($data);
        }
        if($result){
//            return json(['status'=>true,'msg'=>'申请成功']);
            datamsg(1, "申请成功");
        }else{
            datamsg(400, "申请失败");
        }
    }

    
}