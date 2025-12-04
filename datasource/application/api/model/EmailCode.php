<?php
declare(strict_types=1);

namespace app\api\model;

use think\Exception;

final class EmailCode extends \app\internal\model\EmailCode
{
    // 验证码长度
    const CODE_LENGTH = 6;
    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;

    // 更新时间字段
    protected $updateTime = false;

    // 新增自动完成列表
    protected $insert = ['sms_code'];

    /**
     * 订单号 设置器
     *
     * @return string
     * @throws \Exception
     */
    protected function setSmsCodeAttr(): string
    {
        return self::generateCode();
    }

    /**
     * 生成验证码
     * @return string
     */
    private static function generateCode(): string
    {
        $min = pow(10, (self::CODE_LENGTH - 1));
        $max = pow(10, self::CODE_LENGTH) - 1;
        return (string)rand($min, $max);
    }

    /**
     * @throws Exception
     */
    public static function fetchTodayCountByEmail(string $email): int
    {
        return (new self)->where('email', $email)
            ->whereTime('create_time', 'd')
            ->count();
    }

    /**
     * 根据邮箱获取最新验证码
     * @param string $mail
     * @param int $type
     * @return self|null
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function fetchTypeLastByMail(string $mail, int $type): ?self
    {
        return (new self)
            ->where('email', $mail)
            ->where('type', $type)
            ->order('id DESC')
            ->find();
    }

    // /**
    //  * @description 根据邮箱获取最新验证码
    //  * @param $email
    //  * @param $type 1:注册,2:短信快捷登录,3:找回密码,修改密码,4:绑定子账号,5:设置、修改支付密码,6:修改手机号,7:商家入驻申请,8:商家入驻订单,9:商品下单
    //  * @return object
    //  */
    // public function getCodeByEmail($email,$type){
    //     $info = $this->where('email',$email)->where('type',$type)->order('id DESC')->find();
    //     return $info;
    // }
    //
    // public function getTodayCountByEmail($email){
    //     $count = $this->where('email',$email)->whereTime('create_time','d')->count();
    //     return $count;
    // }

    /**
     * 设置邮箱
     *
     * @param string $email
     * @return void
     */
    public function setEmail(string $email)
    {
        $this->setAttr('email', $email);
    }

    /**
     * 设置类型
     * @param int $type
     * @return void
     */
    public function setType(int $type): void
    {
        $this->setAttr('type', $type);
    }

    /**
     * 设置IP
     *
     * @param string $ip
     * @return void
     */
    public function setIp(string $ip): void
    {
        $this->setAttr('ip', $ip);
    }
}
