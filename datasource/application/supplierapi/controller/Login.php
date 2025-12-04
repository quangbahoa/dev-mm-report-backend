<?php

namespace app\supplierapi\controller;

use app\common\model\EmailCode;
use app\Service\LockService;
use think\Db;

class Login extends Common{

    //账号密码登录
    public function login(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }
        if(!input('post.account') || !input('post.password')){
            datamsg(400,'账号或密码不能为空');
        }

        $account = input('post.account');
        $password = md5(input('post.password'));

        // 支持手机号或密码登录
        $info = Db::name('user')->where(['email' => $account, 'password' => $password, 'is_cancel' => 1])->find();
        if (empty($info)) {
            $info = Db::name('user')->where(['phone' => $account, 'password' => $password, 'is_cancel' => 1])->find();
        }

        if(empty($info)){
            datamsg(400,'账号或密码错误');
        }

        $token = Db::name('member_token')->where('supplier_id',$info['id'])->value('token');
        if (empty($token)){
            $token = settoken();
            //新增token
            Db::name('member_token')->insert(['token'=>$token,'supplier_id'=>$info['id']]);
        }

        //更新登录状态
        Db::name('user')->where('id',$info['id'])->update(['login_ip'=>request()->ip(),'login_time'=>time()]);

        datamsg(200,'成功',['token'=>$token,'info'=>$info]);
    }

    //邮箱注册
    public function register(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }




        // 参数验证
        $validate = validate('LoginRegister');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $email = trim((string)input('post.email'));
        $code = trim((string)input('post.code'));
        $password = md5(trim((string)input('post.password')));
        $country_code = trim((string)input('post.country_code'));

        $lock_key = 'email:register:'.$email;
        LockService::checkLock($lock_key, 10);

        if (Db::name('user')->where('email', $email)->count() > 0) {
            datamsg(400, '该邮箱已注册');
        }

        $checkSmsCode = (new EmailCode())->checkSmsCode($code,$email,9);
        if($checkSmsCode['status'] == 400){
            datamsg(400,$checkSmsCode['mess']);
        }
        unset($checkSmsCode);

        //创建账号
        Db::name('user')->insert([
            'user_name'    => get_random_string(10),
            'email'        => $email,
            'country_code' => $country_code,
            'password'     => $password,
            'regtime'      => time(),
        ]);
        datamsg(200, '注册成功');
    }

    //忘记密码
    public function password(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }
        if(!input('post.email') || !input('post.password')){
            datamsg(400,'邮箱或密码不能为空');
        }
        if(!input('post.code')){
            datamsg(400,'验证码不能为空');
        }
        $email = input('post.email');
        $code = input('post.code');
        $password = md5(input('post.password'));

        $has = Db::name('user')->where('email', $email)->where('password', $password)->find();
        if ($has != null) {
            datamsg(400,'新密码不能和旧密码相同');
        }

        $emailCodeModel = new EmailCode();
        $checkSmsCode = $emailCodeModel->checkSmsCode($code,$email,10);
        if($checkSmsCode['status'] == 400){
            datamsg(400,$checkSmsCode['mess']);
        }

        //更新密码
        Db::name('user')->where('email',$email)->update(['password'=>$password]);
        datamsg(200,'成功');
    }

    //国家码
    public function country(){
        $list = Db::name('country')
            ->field('id,country_cname,country_bname,country_code,country_img')
            ->where('checked',1)
            ->order(['status'=>'desc','id'=>'asc'])
            ->select();
        datamsg(200,'成功',$list);
    }
}