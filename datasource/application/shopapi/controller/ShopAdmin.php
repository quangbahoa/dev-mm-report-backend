<?php
namespace app\shopapi\controller;
use app\common\model\EmailCode;
use app\shopapi\controller\Common;
use app\common\model\SmsCode as SmsCodeModel;
use think\Db;

class ShopAdmin extends Common{

    //获取店铺登录账号信息
    public function getShopAdminInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $shop_admin_id = $tokenRes['shop_admin_id'];
        }
        $shopName = db('shop_admin')->where('id',$shop_admin_id)->field('id,phone,user_name as email')->find();
        //判断用户是手机登录还是邮箱登录
        if($shopName['phone']){
            $shopName['type'] = 0;//邮箱
        }else{
            $shopName['type'] = 1;//手机
        }
        datamsg(200, '获取店铺登录账号信息成功',$shopName);

    }

    //修改登录账号、密码
    public function editShopAccount(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $data = input('post.shop_admin_info');
        $data = json_decode($data,true);
        if(empty($data['old_password']) || empty($data['password']) || empty($data['confirm_password'])) {
            datamsg(400, '新、旧、确认密码不能为空');
        }
        $shopAdmin = db('shop_admin')->where('user_name',$data['user_name'])->find();
        if(!empty($shopAdmin)){
            if($shopAdmin['shop_id'] != $adminId){
                datamsg(400, '登录账户已存在！');
            }
        }
        $old_pwd = md5($data['old_password']);
        $admin_password = Db::name('shop_admin')->where('id',$adminId)->value('password');

        if($admin_password != $old_pwd){
            datamsg(400, '旧密码错误');
        }
        if(!preg_match("/^[a-zA-Z0-9]{5,14}$/", $data['password'])){
            datamsg(400, '新密码为6-15位数字、英文、下划线组成');
        }

        if($data['password'] == $data['old_password']){
            datamsg(400, '新密码不能和旧密码相同');
        }

        if($data['confirm_password'] != $data['password']){
            datamsg(400, '确认密码不正确');
        }

        // 启动事务
        Db::startTrans();
        try{
            if(preg_match('/^\d+$/i',$data['user_name'])){      //判断账号输入的是不是全部是数字
                Db::name('shop_admin')->update(array('password'=>md5($data['password']),'id'=>$adminId,'user_name'=>$data['user_name'],'phone'=>$data['user_name']));
            }else{
                if (filter_var($data['user_name'], FILTER_VALIDATE_EMAIL)) {
                    Db::name('shop_admin')->update(array('password'=>md5($data['password']),'id'=>$adminId,'user_name'=>$data['user_name'],'phone'=>""));
                } else {
                    datamsg(400, '输入的账号错误，必须是电话或者邮箱');
                }
            }
            // 提交事务
            Db::commit();
            datamsg(200, '修改登录账号和密码成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '修改登录账号和密码失败');
        }
    }

    //更改支付密码
    public function addpaypwd(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $data = input('post.shop_admin_info');
        $data=html_entity_decode($data);
        $data = json_decode($data,true);

        if (!$data['paypwd'] || !preg_match("/^\\d{6}$/", $data['paypwd'])) {
            datamsg(400, '支付密码只能为6位数字组成');
        }

        if (!$data['confirm_pwd'] || $data['confirm_pwd'] != $data['paypwd']) {
            datamsg(400, '确认密码不正确');
        }

//        if($data['type'] == 0){
//            $smsCodeModel = new SmsCodeModel();
//            $checkSmsCode = $smsCodeModel->checkSmsCode($data['phonecode'],$data['phone'],5);
//        }else{
//            $emailCodeModel = new EmailCode();
//            $checkSmsCode = $emailCodeModel->checkSmsCode($data['phonecode'],$data['user_name'],5);
//        }

//        if($checkSmsCode['status'] == 400){
//            datamsg(400,$checkSmsCode['mess']);
//        }
        // 启动事务
        Db::startTrans();
        try {
            Db::name('shop_admin')->update(array('id' => $adminId, 'paypwd' => md5($data['paypwd'])));
            // 提交事务
            Db::commit();
            datamsg(200, '设置支付密码成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '设置支付密码失败');
        }
    }

    // //更手机号码
    // public function editphone(){
    //     if(request()->isPost()){
    //         $adminId = session('shopadmin_id');
    //         if(input('post.phone') && preg_match("/^1[3456789]{1}\\d{9}$/", input('post.phone'))){
    //             $phone = input('post.phone');
    //             $infos = Db::name('shop_admin')->where('phone',$phone)->field('id')->find();
    //             if(!$infos){
    //                 $adminphone = Db::name('shop_admin')->where('id',$adminId)->value('phone');
    //                 if($adminphone != $phone){
    //                     if(input('post.phonecode')){
    //                         $code = input('post.phonecode');
    //                         $smsCodeModel = new SmsCodeModel();
    //                         $checkSmsCode = $smsCodeModel->checkSmsCode($code, $phone, 6);
    //                         if($checkSmsCode['status'] == 1){
    //                             $data = array();
    //                             $data['phone'] = $phone;
    //                             $data['id'] = $adminId;
    //                             // 启动事务
    //                             Db::startTrans();
    //                             try{
    //                                 Db::name('shop_admin')->update($data);
    //                                 // 提交事务
    //                                 Db::commit();
    //                                 $value = array('status'=>1,'mess'=>'更换登录手机号成功');
    //                             } catch (\Exception $e) {
    //                                 // 回滚事务
    //                                 Db::rollback();
    //                                 $value = array('status'=>0,'mess'=>'更换登录手机号失败');
    //                             }
    //                         }else{
    //                             $value = array('status'=>0,'mess'=>$checkSmsCode['mess']);
    //                         }
    //                     }else{
    //                         $value = array('status'=>0, 'mess'=>'请填写手机验证码');
    //                     }
    //                 }else{
    //                     $value = array('status'=>0, 'mess'=>'新手机号与旧手机号不能相同');
    //                 }
    //             }else{
    //                 $value = array('status'=>0, 'mess'=>'手机号已存在');
    //             }
    //         }else{
    //             $value = array('status'=>0, 'mess'=>'请填写正确的手机号码');
    //         }
    //         return json($value);
    //     }else{
    //         $adminId = session('shopadmin_id');
    //         $peizhi = Db::name('config')->where('ename','messtime')->field('value')->find();
    //         $this->assign('messtime',$peizhi['value']);
    //         return $this->fetch();
    //     }
    // }
}