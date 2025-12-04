<?php
namespace app\shopapi\controller;

use app\common\model\SmsCode as SmsCodeModel;
use think\Db;

class Login extends Common{

    const PHONE_COUNTRY_CODE          = 84;

    /**
     * @deprecated 已废弃 改用 Auth/login
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function login(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }
        if(!input('post.phone') || !input('post.password')){
            datamsg(400,'手机号或密码不能为空');
        }
        $phone = input('post.phone');
        $password = md5(input('post.password'));

        //手机号才要验证
        if (is_numeric($phone)) {
            $phoneCheck = phoneCheck($phone, self::PHONE_COUNTRY_CODE);
            if ($phoneCheck === false) {
                datamsg(400, lang("电话号码格式错误"));
            } else {
                $phone = $phoneCheck;
            }
        }

        $info = Db::name('shop_admin')->where(['phone|user_name'=>$phone,'is_delete'=>0])->find();
        if(!$info){
            datamsg(400,'手机号不存在');
        }
        if ($info['password'] != $password){
            datamsg(400,'密码错误');
        }
        if($info['open_status'] == 0){
            datamsg(400,'账号已锁定，登录失败');
        }

        $token = $this->get_token($info['id']);
        //更新登录状态
        Db::name('shop_admin')->where('id',$info['id'])->update(['login_ip'=>request()->ip(),'login_time'=>time()]);

        //是否完成商家认证
        $check = [];
        if ($info['shop_id'] == 0){
            $check = $this->check($info,1);
        }else{
            $shops = Db::name('shops')->where('id',$info['shop_id'])->find();
            if($shops['normal'] != 1){
                datamsg(400,'您的店铺已注销，登录失败');
            }
        }

        datamsg(200, '登录成功', ['token'=>$token['token'],'info'=>$info,'check'=>$check]);
    }

    //短信验证码登录
    public function sms_login(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }
        if(!input('post.phone') || !input('post.code')){
            datamsg(400,'手机号或验证码不能为空');
        }
        $phone = input('post.phone');
        $code = input('post.code');

        $phoneCheck = phoneCheck($phone, self::PHONE_COUNTRY_CODE);
        if($phoneCheck===false){
            datamsg(400,lang("电话号码格式错误"));
        }else{
            $phone = $phoneCheck;
        }

        $smsCodeModel = new SmsCodeModel();
        $result = $smsCodeModel->checkSmsCode($code,$phone,2);
        if ($result['status'] != 200){
            datamsg(400,$result['mess']);
        }

        //商家信息
        $info = Db::name('shop_admin')
            ->where('phone', $phone)
            ->where('is_delete', 0)
            ->find();
        if($info['open_status'] == 0){
            datamsg(400,'账号已锁定，登录失败');
        }

        $token = $this->get_token($info['id']);

        //更新登录状态
        Db::name('shop_admin')->where('id',$info['id'])->update(['login_ip'=>request()->ip(),'login_time'=>time()]);

        //是否完成商家认证
        $check = [];
        if ($info['shop_id'] == 0){
            $check = $this->check($info,1);
        }else{
            $shops = Db::name('shops')->where('id',$info['shop_id'])->find();
            if($shops['normal'] != 1){
                datamsg(400,'您的店铺已注销,登录失败');
            }
        }

        datamsg(200, '登录成功', ['token'=>$token['token'],'info'=>$info,'check'=>$check]);
    }

    //注册用户
    public function register()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        // 参数验证
        $validate = validate('LoginRegister');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $country_code = (string)input('post.country_code');
        $phone        = (string)input('post.phone');
        $code         = (string)input('post.code');
        $password     = (string)input('post.password');
        $invite_code  = (string)input('post.invite_code');

        if (
            $invite_code !== ''
            && (int)Db::name('shops')->where('recode', $invite_code)->count() === 0
        ) {
            datamsg(400, '邀请码错误');
        }

        $phoneCheck = phoneCheck($phone, $country_code);
        if($phoneCheck===false){
            datamsg(400, lang("电话号码格式错误"), array('status' => 400));
        }else{
            $phone = $phoneCheck;
        }


        $result = (new SmsCodeModel())->checkSmsCode($code, $phone, 1);
        if ($result['status'] != 200) {
            datamsg(400, $result['mess']);
        }
        unset($result);

        if (Db::name('shop_admin')->where('phone', $phone)->count() > 0) {
            datamsg(400, '手机号已存在');
        }

        //创建用户
        Db::name('shop_admin')->insert([
            'country_code' => $country_code,
            'phone'        => $phone,
            'password'     => md5($password),
            'addtime'      => time(),
            'invite_code'  => $invite_code,
        ]);

        datamsg(200, '成功');
    }

    //重置密码验证短信
    public function check_code(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }
        if(!input('post.phone') || !input('post.code')){
            datamsg(400,'手机号或验证码不能为空');
        }
        $phone = input('post.phone');
        $code = input('post.code');

        $phoneCheck = phoneCheck($phone, self::PHONE_COUNTRY_CODE);
        if($phoneCheck===false){
            datamsg(400,lang("电话号码格式错误"));
        }else{
            $phone = $phoneCheck;
        }

        $smsCodeModel = new SmsCodeModel();
        $result = $smsCodeModel->checkSmsCode($code,$phone,3);
        if ($result['status'] != 200){
            datamsg(400,$result['mess']);
        }
        $info = Db::name('shop_admin')->where('phone',$phone)->find();
        $token = $this->get_token($info['id']);
        datamsg(200, '成功',['token'=>$token['token']]);
    }

    //重置密码
    public function reset(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_admin_id = $tokenRes['shop_admin_id'];
        }
        if(!input('post.password') || !input('post.pwd')){
            datamsg(400,'参数错误');
        }

        $password = input('post.password');
        $pwd = input('post.pwd');

        if ($password !== $pwd){
            datamsg(400,'重复密码不一致');
        }

        //更新密码
        Db::name('shop_admin')->where('id',$shop_admin_id)->update([
            'password'=>md5($password)
        ]);
        datamsg(200, '成功');
    }

    //获取token
    public function get_token($shop_admin_id){
        $token = Db::name('member_token')->where('shop_admin_id',$shop_admin_id)->find();
        if (empty($token)){
            $insert_member_token = Db::name("member_token")->insertGetId([
                "token"=>md5(uniqid()),
                "shop_admin_id"=>$shop_admin_id
            ]);
            if(!$insert_member_token){
                datamsg(400,"生成商家token失败");
            }
            $token = Db::name('member_token')->where('id',$insert_member_token)->find();
        }
        return $token;
    }

    //商家认证
    public function check($info,$type,$shopId=null){
        $check['email'] = $check['apply'] = $check['apply_fail'] = $check['pay'] = $check['pay_fail'] = '';
        if ($type == 1){//入驻状态验证
            $check['type'] = 1;
            //是否完成邮箱认证
            $user_info = Db::name('member')->where('phone',$info['phone'])->find();
            if ($user_info){
                $check['email'] = 1;
            }

            //是否完成入驻申请
            $apply = Db::name('apply_info')->where('shop_admin_id',$info['id'])->order('id','desc')->find();
            if ($apply){
                if ($apply['checked'] == 0){
                    $check['apply'] = 1;
                }elseif ($apply['checked'] == 1){
                    $check['apply'] = 2;
                }else{
                    $check['apply'] = 3;
                    $check['apply_fail'] = $apply['remarks'];
                }
                $apply_config = Db::name('apply_config')->where(['id'=>1,'status'=>1])->find();
                //是否缴纳保证金
                $shop_admin_data = Db::name('shop_admin')->where(['id'=>$info['id']])->field('id,rz_pay,rz_amount,zy_pay,zy_amount')->find();
                if($apply_config && $apply_config['amount']>0){
                    $check['pay'] = $shop_admin_data['rz_pay'];
                    if($shop_admin_data['rz_pay']==3){
                        $rz_order = Db::name('rz_pic')->where(['apply_id'=>$apply['id']])->order('id','DESC')->find();
                        $check['pay_fail'] = $rz_order['remarks'];
                    }
                }else{
                    //当入驻保证金没有开启时，默认缴纳0保证金
                    // 删除 严重 bug
                    // if($shop_admin_data['rz_pay']==0){
                    //     do {
                    //         $recode = chr(rand(65, 72)) . rand(1000000, 9999999);
                    //     } while (Db::name('shops')->where('recode', $recode)->count());
                    //     $shop_service_rate = Db::name('config')->where('ename','shop_service_rate')->value('value');
                    //     //添加店铺信息
                    //     $shop_id = Db::name('shops')->insertGetId([
                    //         'shop_name'=>$apply['shop_name'],
                    //         'duty_number'=>$apply['duty_number'],
                    //         'recode'=>$recode,
                    //         'contacts'=>$apply['apply_type'] == 1 ? $apply['contacts'] : $apply['faren_name'],
                    //         'telephone'=>$apply['apply_type'] == 1 ? $apply['telephone'] : $apply['fixed_phone'],
                    //         'logo'=>$apply['logo'],
                    //         'goods_fen'=>5,
                    //         'fw_fen'=>5,
                    //         'wuliu_fen'=>5,
                    //         'zonghe_fen'=>5,
                    //         'shop_leixing'=>2,
                    //         'addtime'=>time(),
                    //         'service_rate'=>$shop_service_rate,
                    //     ]);
                    //     if($apply['invite_code']){
                    //         $invite_shops = Db::name('shops')->where(['recode'=>$apply['invite_code']])->find();
                    //         if($invite_shops){
                    //             Db::name('shop_recommend')->insert([
                    //                 'shop_id' => $shop_id,
                    //                 'pid' => $invite_shops['id'],
                    //                 'add_time' => time(),
                    //             ]);
                    //         }
                    //     }
                    //     //添加商家经营分类
                    //     $cate_id = Db::name('manage_apply')->where('apply_id',$apply['id'])->value('cate_id');
                    //     $categories = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();
                    //     $cateIds  = get_all_child($categories, $cate_id);
                    //     $cateIds[] = $cate_id;
                    //     foreach ($cateIds as $cateId){
                    //         Db::name('shop_management')->insert(array('shop_id'=>$shop_id,'cate_id'=>$cateId));
                    //     }
                    //     //添加店铺钱包
                    //     Db::name('shop_wallet')->insert(['shop_id'=>$shop_id]);
                    //     //更新账号关联店铺id
                    //     Db::name('shop_admin')->where('id',$apply['shop_admin_id'])->update(['shop_id'=>$shop_id,'rz_pay'=>2,'rz_amount'=>0]);
                    //     Db::name('member')->where('id',$apply['user_id'])->update(['shop_id'=>$shop_id]);
                    // }
                    $check['pay'] = 2;
                    $check['pay_fail'] = '';
                }
            }
        }else{//自营状态认证
            $check['type'] = 2;
            // 自营保证金
            $apply_config = Db::name('apply_config')->where(['id'=>2,'status'=>1])->find();
            if($apply_config && $apply_config['amount']>0){
                //是否缴纳保证金
                $shop_admin_data = Db::name('shop_admin')->where(['id'=>$info['id']])->field('id,rz_pay,rz_amount,zy_pay,zy_amount')->find();
                $check['pay'] = $shop_admin_data['zy_pay'];
                if($shop_admin_data['zy_pay']==3){
                    $rz_order = Db::name('rz_pic')->where(['shop_admin_id'=>$info['id'],'type'=>2])->order('id','DESC')->find();
                    $check['pay_fail'] = $rz_order['remarks'];
                }
//                $zy_pic = Db::name('rz_pic')->where(['shop_admin_id'=>$info['id'],'type'=>2])->find();
//                if (!empty($zy_pic)){
//                    if ($zy_pic['checked'] == 0){
//                        $check['pay'] = 1;//待审核
//                    }elseif ($zy_pic['checked'] == 2){
//                        $check['pay'] = 2;//已拒绝
//                        $check['pay_fail'] = $zy_pic['remarks'];
//                    }
//                }
            }else {
                $check['pay'] = 2;
            }
        }
        return $check;
    }

    //商家入驻状态验证
    public function apply(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $shop_admin_id = $tokenRes['shop_admin_id'];
        if (!input('post.type') || !in_array(input('post.type'),[1,2])){
            datamsg(400,'参数错误');
        }
        $type = input('post.type');

        $info = Db::name('shop_admin')
            ->field('id,phone,open_status,shop_id,user_name')
            ->where('id',$shop_admin_id)
            ->find();
        $check = $this->check($info,$type,$shopId);
        datamsg(200, '成功', ['info'=>$info,'check'=>$check]);
    }
}
