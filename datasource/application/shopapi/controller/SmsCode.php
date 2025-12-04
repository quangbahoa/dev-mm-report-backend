<?php

namespace app\shopapi\controller;

use app\common\model\SmsCode as SmsCodeModel;
use think\Db;
use think\Validate;
use function app\internal\phoneNumberCreate;

class  SmsCode extends Common
{
    /**
     * 发送验证码
     *
     * @return \think\Response
     */
    public function send()
    {
        $data['phone'] = input('param.phone');
        $data['type'] = input('param.type');
        /** @var Validate $validate */
        $validate = $this->validate($data,'SmsCode.send');
        if($validate !== true){
            datamsg(0, $validate->getError());
        }
        unset($validate);

        try {
            $data['phone'] = phoneNumberCreate($data['phone'])->number();
        } catch (\Exception $e) {
            datamsg(0,'手机号码格式错误');
        }

        // 发送频率验证
        // step1 验证今日发送最大次数
        $smsCodeModel = new SmsCodeModel();
        $todayCount = $smsCodeModel->getTodayCountByPhone($data['phone']);
        $dayMaxCount = get_config_value('maxcodenum');
        if($todayCount >= $dayMaxCount){
            datamsg(0,'发送失败，今日发送次数已达到最大限制');
        }
        // step2 验证发送间隔时间
        $lastSmsCode = $smsCodeModel->getSmsCodeByPhone($data['phone'],$data['type']);
        $interval = get_config_value('messtime');
        if(isset($lastSmsCode) && (time() - $lastSmsCode['create_time']) < $interval){
            datamsg(0,'发送失败，'.$interval.'s内只能发送一次');
        }

        // 验证码类型：1:注册,2:短信快捷登录,3:找回密码，修改密码,4:修改资料短信验证，5:修改手机号,6:修改手机号认证原手机
        switch ($data['type']){
            case 1: //注册
                $re = Db::name('shop_admin')->where('phone',$data['phone'])->find();
                if($re){
                    datamsg(0,'该手机号已注册');
                }
                break;
            case 2: // 短信快捷登录
                $re = Db::name('shop_admin')->where('phone',$data['phone'])->find();
                if(empty($re)){
                    datamsg(0,'账号不存在');
                }
                break;
            case 3: // 找回密码,修改密码
                $re = Db::name('shop_admin')->where('phone',$data['phone'])->find();
                if(empty($re)){
                    datamsg(0,'账号不存在');
                }
                break;
            case 4: // 修改资料短信验证
                $re = Db::name('shop_admin')->where('phone',$data['phone'])->find();
                if(empty($re)){
                    datamsg(0,'账号不存在');
                }
                break;
            case 5: // 修改手机号
                $re = Db::name('shop_admin')->where('phone',$data['phone'])->find();
                $res = Db::name('member')->where('phone',$data['phone'])->find();
                $reS = Db::name('user')->where('phone',$data['phone'])->find();
                if($re || $res || $reS){
                    datamsg(0,'手机号已存在');
                }
                break;
            case 6: // 修改手机号认证原手机
                $re = Db::name('shop_admin')->where('phone',$data['phone'])->find();
                if(empty($re)){
                    datamsg(0,'账号不存在');
                }
                break;
        }
        $data['sms_code'] = create_sms_code();
        $data['ip'] = request()->ip();
//        $sendRes = send_sms($data['phone'],$data['sms_code'],1);
        $sendRes = send_sms_new($data['phone'], $data['sms_code'].'', 'muamau_otp_web');
        if($sendRes['code'] == "Success"){
//        if(true){
            $res = $smsCodeModel::create($data);
            if($res){
                datamsg(1,'验证码发送成功');
            }else{
                datamsg(0,'验证码发送失败');
            }
        }else{
            datamsg(0,'验证码发送失败',$sendRes);
        }

    }

    public function checkSmsCode($userSmsCode, $phone, $type)
    {
        $data['sms_code'] = $userSmsCode;
        $data['phone']    = $phone;
        $data['type']     = $type;
        $smsCodeModel     = new SmsCodeModel();
        $result           = $smsCodeModel->checkSmsCode($data['sms_code'], $data['phone'], $data['type']);
        if ($result['status'] == 400) {
            return array('status' => 0, 'mess' => $result['mess']);
        } else {
            return array('status' => 1, 'mess' => '验证码有效');
        }
    }
}
