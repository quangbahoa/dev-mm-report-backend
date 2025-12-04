<?php

namespace app\supplierapi\controller;

use app\common\model\EmailCode;
use think\Db;

class  User extends Common{

    //个人信息
    public function info(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        $info = Db::name('user')
            ->field('user_name,headimgurl,email,phone,balance,paypwd')
            ->where('id',$uid)
            ->find();
        $info['paypwd'] = empty($info['paypwd']) ? 0 : 1;
        //银行卡数量
        $info['bankcard'] = Db::name('user_bankcard')->where('uid',$uid)->count();

        //待支付订单数量
        $info['order_pay'] = Db::name('user_order')->where(['uid'=>$uid,'status'=>0])->count();
        //待发货订单数量
        $info['order_send'] = Db::name('user_order')->where(['uid'=>$uid,'status'=>1])->count();
        //待收货订单数量
        $info['order_take'] = Db::name('user_order')->where(['uid'=>$uid,'status'=>2])->count();

        datamsg(200,'成功',$info);
    }

    //编辑资料认证邮箱验证码
    public function code(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }

        if (!input('post.code') || !input('post.email')){
            datamsg(400, '缺少参数');
        }
        $code = input('post.code');
        $email = input('post.email');

        $emailCodeModel = new EmailCode();
        $checkSmsCode = $emailCodeModel->checkSmsCode($code,$email,12);
        if($checkSmsCode['status'] == 400){
            datamsg(400,$checkSmsCode['mess']);
        }
        datamsg(200,'成功');
    }

    /**
     * 更改邮箱/登录密码/支付密码
     * @return void
     * @throws \think\Exception
     */
    public function change()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $uid = $tokenRes['supplier_id'];

        // 参数验证
        $validate = validate('UserChange');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $type = (int) input('post.type');

        if ($type === 1 || $type === 2) { // 更改登录密码/支付密码
            $password = trim((string)input('post.password'));
            $user = Db::name('user')->where('id', $uid)->find();
//            if ($password == trim((string)input('post.pass_word'))) {
//                datamsg(400, '新密码不能和旧密码相同');
//            }
            if ($type === 1) {
                if (md5($password) == $user['password']) {
                    datamsg(400, '新密码不能和旧密码相同');
                }
            }
            if ($type === 2) {
                if (md5($password) == $user['paypwd']) {
                    datamsg(400, '新密码不能和旧密码相同');
                }
            }
            try {
                if ($type === 1) {
                    // 更改登录密码
                    Db::name('user')->where('id', $uid)->update([
                        'password' => md5($password)
                    ]);
                }

                if ($type === 2) {
                    // 更改支付密码
                    Db::name('user')->where('id', $uid)->update([
                        'paypwd' => md5($password)
                    ]);
                }
                datamsg(200, '成功');
            } catch (\Exception $e) {
                datamsg(400, '失败');
            }
        }

        if ($type === 3) { // 更改邮箱
            $email = trim((string) input('post.email'));
            if (Db::name('user')->where('email', $email)->count() > 0) {
                datamsg(400, '邮箱已存在');
            }

            try {
                //更改邮箱
                Db::name('user')->where('id', $uid)->update(['email' => $email]);
                datamsg(200, '成功');
            } catch (\Exception $e) {
                datamsg(400, '失败');
            }
        }

        datamsg(400, '失败');
    }

    //更改邮箱/登录密码/支付密码
    // public function changeOld(){
    //     $tokenRes = $this->checkToken();
    //     if ($tokenRes['status'] == 400) { // 400返回错误描述
    //         datamsg(400, $tokenRes['mess']);
    //     } else {
    //         $uid = $tokenRes['supplier_id'];
    //     }
    //
    //     if (!input('post.type') || !in_array(input('post.type'),[1,2,3])){
    //         datamsg(400, '缺少参数');
    //     }
    //     $type = input('post.type');
    //
    //     if ($type == 1 || $type == 2){//更改登录密码/支付密码
    //         if (!input('post.password') || !input('post.pass_word')){
    //             datamsg(400, '缺少参数');
    //         }
    //         $password = input('post.password');
    //         $pass_word = input('post.pass_word');
    //         if ($password !== $pass_word){
    //             datamsg(400, '密码不一致');
    //         }
    //         $field = $type == 1 ? 'password' : 'paypwd';
    //         //更改密码
    //         Db::name('user')->where('id',$uid)->update([$field=>md5($password)]);
    //         datamsg(200, '成功');
    //     }else{//更改邮箱
    //         if (!input('post.email')){
    //             datamsg(400, '缺少参数');
    //         }
    //         $email = input('post.email');
    //         $re = Db::name('user')->where('email',$email)->find();
    //         $res = Db::name('member')->where('email',$email)->find();
    //         if (!empty($re) || !empty($res)){
    //             datamsg(400, '邮箱已存在');
    //         }
    //         //是否绑定商家
    //         $user = Db::name('user')->where('id',$uid)->find();
    //
    //         // 启动事务
    //         Db::startTrans();
    //         try {
    //             if ($user['shop_admin_id'] > 0){
    //                 $shop_admin = Db::name('shop_admin')->where('id',$user['shop_admin_id'])->find();
    //                 if (empty($shop_admin)){
    //                     datamsg(400, '信息错误');
    //                 }
    //                 //同步更改user表邮箱
    //                 Db::name('member')->where('id',$shop_admin['user_id'])->update(['email'=>$email]);
    //             }
    //             //更改邮箱
    //             Db::name('user')->where('id',$uid)->update(['email'=>$email]);
    //
    //             // 提交事务
    //             Db::commit();
    //             datamsg(200, '成功');
    //         } catch (\Exception $e) {
    //             // 回滚事务
    //             Db::rollback();
    //             datamsg(400, '失败');
    //         }
    //     }
    // }

    //编辑基本资料
    public function edit(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $uid = $tokenRes['supplier_id'];
        }

        if (input('post.user_name')){
            $data['user_name'] = input('post.user_name');
        }
        if (input('post.headimgurl')){
            $data['headimgurl'] = input('post.headimgurl');
        }
        if (!empty($data)){
            Db::name('user')->where('id',$uid)->update($data);
        }
        datamsg(200,'成功');
    }
}
