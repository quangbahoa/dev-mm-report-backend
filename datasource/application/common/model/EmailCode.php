<?php
namespace app\common\model;
use think\Db;
use think\Model;
use app\common\model\Config;
use app\common\validate\EmailCode as EmailCodeValidate;
use app\api\model\Member as MemberModel;

class EmailCode extends Model
{
    protected $autoWriteTimestamp = true;
    protected $updateTime = false;
    protected static $instance = null;

    public static function instance($options = []){
        if (is_null(self::$instance)) {
            self::$instance = new static($options);
        }
        return self::$instance;
    }

    protected function getCreateTimeAttr(){
        return $this->getData('create_time');
    }

    /**
     * @description 根据邮箱获取最新验证码
     * @param $email
     * @param $type 1:注册,2:短信快捷登录,3:找回密码,修改密码,4:绑定子账号,5:设置、修改支付密码,6:修改手机号,7:商家入驻申请,8:商家入驻订单,9:商品下单
     * @return object
     */
    public function getCodeByEmail($email,$type){
        $info = $this->where('email',$email)->where('type',$type)->order('id DESC')->find();
        return $info;
    }

    /**
     * 获取今日发送次数
     *
     * @param $email
     * @return int|string
     * @throws \think\Exception
     */
    public function getTodayCountByEmail($email){
        $count = $this->where('email',$email)->whereTime('create_time','d')->count();
        return $count;
    }

    public function checkSmsCode($userSmsCode,$email,$type, $check_use = true){
        $data['sms_code']= $userSmsCode;
        $data['email'] = $email;
        $data['type'] = $type;
        $validate = new EmailCodeValidate;
        if (!$validate->scene('check')->check($data)) {
            return array('status'=>400,'mess'=>$validate->getError());
        }
//        if($userSmsCode=='090966'){
//            return array('status'=>200,'mess'=>lang('验证码有效'));
//        }
        $systemSmsCode = $this->where('email',$email)->where('type',$type)->order('id DESC')->find();

        if ($systemSmsCode == null){
            return array('status'=>400,'mess'=>lang('验证码错误'));
        }
        if ($check_use == true && $systemSmsCode['is_use'] == 1){
            return array('status'=>400,'mess'=>lang('验证码错误'));
        }
        if($userSmsCode != $systemSmsCode['sms_code']){
            return array('status'=>400,'mess'=>lang('验证码错误'));
        }

        if ($systemSmsCode['is_use'] == 1){
            $this->where('id', $systemSmsCode['id'])->delete();
        }else{
            $this->where('id', $systemSmsCode['id'])->update(['is_use' => 1]);
        }


        $configModel = new Config();
        $validTime = $configModel->getConfigByName('mess_valid_time');
        if(time()-$systemSmsCode['create_time'] > $validTime*60){
            return array('status'=>400,'mess'=>lang('验证码已过期'));
        }else{
            return array('status'=>200,'mess'=>lang('验证码有效'));
        }
    }

    /**
     * @description 发送验证码
     * @param $email
     * @param $type 验证码类型：10:注册
     * @param $param 变量参数，多个参数使用英文逗号隔开（如：param=“a,b,c”）
     * @return array
     */
    public function send($email,$type,$param=''){

        // 发送频率验证
        // step1 验证今日发送最大次数
        $todayCount = $this->getTodayCountByEmail($email);
        $dayMaxCount = get_config_value('maxcodenum');
        if($todayCount >= $dayMaxCount){
            return array('status'=>400,'mess'=>'发送失败，今日发送次数已达到最大限制');
        }

        // step2 验证发送间隔时间
        $lastSmsCode = $this->getCodeByEmail($email,$type);
        $interval = get_config_value('messtime');
        if(isset($lastSmsCode) && (time() - $lastSmsCode['create_time']) < $interval){
            return array('status'=>400,'mess'=>lang('发送失败，').$interval.lang('s内只能发送一次'));
        }

        $validMinutes = intval(get_config_value('mess_valid_time'));
        $data['sms_code'] = create_sms_code();
        $data['ip'] = request()->ip();
        $data['email'] = $email;
        $data['type'] = $type;

        switch ($type){
            case 1: //注册
                $userModel = new MemberModel();
                $getCodeByEmail = $userModel::getByEmail($email);
                if($getCodeByEmail){
                    return array('status'=>400,'mess'=>'该邮箱已注册');
                }
                break;
            case 2: // 登录
                $userModel = new MemberModel();
                $getUserByEmail = $userModel::getByEmail($email);
                if(!$getUserByEmail){
                    return array('status'=>400,'mess'=>'该邮箱未注册');
                }
                break;
            case 3: // 找回密码,修改密码
                $userModel = new MemberModel();
                $getUserByEmail = $userModel::getByEmail($email);
                if(!$getUserByEmail){
                    return array('status'=>400,'mess'=>'该邮箱未注册');
                }
                break;
            case 4: // 认证邮箱
                $re = Db::name('member')->where(['email'=>$email])->find();
                if (!$re){
                    return array('status'=>400,'mess'=>'该邮箱不存在');
                }
                break;
            case 5: // 设置、修改支付密码
                $userModel = new MemberModel();
                $getUserByEmail = $userModel::getByEmail($email);
                if(!$getUserByEmail){
                    return array('status'=>400,'mess'=>'该邮箱未注册');
                }
                break;
            case 6: // 修改手机号
                $userModel = new MemberModel();
                $getUserByEmail = $userModel::getByEmail($email);
                if(!$getUserByEmail){
                    return array('status'=>400,'mess'=>'该邮箱未注册');
                }
                break;
                // $userModel = new MemberModel();
                // $getUserByEmail = $userModel::getByEmail($email);
                // if($getUserByEmail){
                //     return array('status'=>400,'mess'=>'该邮箱已存在');
                // }
                // break;
            case 7: // 商家入驻申请
                $re = Db::name('member')->where(['email'=>$email])->where('phone','neq','')->find();
                if ($re){
                    return array('status'=>400,'mess'=>'该邮箱已存在');
                }
                break;
            case 8: // 商家修改邮箱
                $re = Db::name('member')->where(['email'=>$email])->find();
                $res = Db::name('user')->where(['email'=>$email])->find();
                if ($re || $res){
                    return array('status'=>400,'mess'=>'该邮箱已存在');
                }
                break;
            case 9: // 采购平台邮箱注册
                $res = Db::name('user')->where(['email'=>$email])->find();
                if ($res){
                    return array('status'=>400,'mess'=>'该邮箱已存在');
                }
                break;
            case 10: // 采购平台找回密码
                $res = Db::name('user')->where(['email'=>$email])->find();
                if (empty($res)){
                    return array('status'=>400,'mess'=>'邮箱不存在');
                }
                break;
            case 11: // 商家修改邮箱认证原邮箱
                $res = Db::name('member')->where(['email'=>$email])->find();
                if (empty($res)){
                    return array('status'=>400,'mess'=>'邮箱不存在');
                }
                break;
            case 12: // 采购平台修改资料
                $res = Db::name('user')->where(['email'=>$email])->find();
                if (empty($res)){
                    return array('status'=>400,'mess'=>'邮箱不存在');
                }
                break;
            case 13:  //第三方登录邮箱绑定
                $res = Db::name('user')->where(['email'=>$email])->find();
                if ($res){
                    return array('status'=>400,'mess'=>'该邮箱已存在');
                }
                break;
            default:
                return array('status'=>400,'mess'=>'验证码类型错误');
                break;
        }


        $sendRes = send_email($email, $data['sms_code']);
        // $sendRes = ihttp_request('https://yyunion.bbcubest.com/common/upload/send_email',['email'=>$email,'code'=>$data['sms_code']]);
        if($sendRes){
            $res = self::create($data);
            if($res){
                return array('status'=>200,'mess'=>'验证码发送成功');
            }else{
                return array('status'=>400,'mess'=>'验证码发送失败');
            }
        }else{
            return array('status'=>400,'mess'=>'验证码发送失败');
        }
    }
}
