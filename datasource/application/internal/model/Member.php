<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\Exceptions\MemberInsufficientBalanceException;
use app\internal\model\traits\fetcher\IDFetcher;
use think\Model;

/**
 * 会员 基础模型
 *
 * @property-read int $id
 * @property-read int $shop_id 商家id
 * @property-read string $user_name 用户名
 * @property-read string $headimgurl 头像地址
 * @property-read float $balance 余额
 */
class Member extends Model
{
    use IDFetcher;

    const DEFAULT_NO_ENCRYPT_PASSWORD = 'ARYIypB3x7MRVTZaisaHNQDCjEuU9ZMj';

    const SEX_UNKNOWN = 0;
    const SEX_MALE    = 1;
    const SEX_FEMALE  = 2;

    const REGISTER_TYPE_PHONE = 1; // 手机注册
    const REGISTER_TYPE_PHONE_LOGIN = 4; // 本机号码一键注册

// `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
// `user_name` varchar(50) DEFAULT NULL COMMENT '用户名',
// `shop_id` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '关联商家id',
// `balance` decimal(15,2) NOT NULL DEFAULT '0.00' COMMENT '余额',
// `recode` varchar(150) NOT NULL DEFAULT '' COMMENT '推广码',
// `country_code` varchar(10) DEFAULT '' COMMENT '国别码',
// `email` varchar(50) NOT NULL COMMENT '邮箱',
// `phone` varchar(50) NOT NULL DEFAULT '' COMMENT '手机',
// `password` varchar(50) DEFAULT NULL COMMENT '密码',
// `paypwd` varchar(50) DEFAULT NULL COMMENT '支付密码',
// `headimgurl` varchar(255) DEFAULT NULL COMMENT '头像地址',
// `checked` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '1:开启 0:关闭',
// `regtime` int(11) unsigned NOT NULL COMMENT '注册时间',
// `real_name` varchar(50) DEFAULT NULL COMMENT '真实姓名',
// `online` tinyint(1) DEFAULT '0' COMMENT '0:不在线 1:在线',
// `last_login_ip` varchar(100) NOT NULL COMMENT '用户最后登录的ip',
// `live` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '直播权限:1:关闭;2:开启;',
// `xieyi` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '1:同意协议 0:拒绝协议',
// `sex` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '0: 未知 1：男 2：女',
// `birth` varchar(50) NOT NULL DEFAULT '' COMMENT '生日',
// `summary` varchar(644) DEFAULT NULL COMMENT '个人简介',
// `fans_integral` int(11) DEFAULT '0' COMMENT '粉丝积分',
// `wxnum` varchar(50) DEFAULT NULL COMMENT '微信号',
// `qqnum` varchar(50) DEFAULT NULL COMMENT 'qq号',
// `oauth` tinyint(1) unsigned DEFAULT '0' COMMENT '第三方登录标识 1:微信登录',
// `openid` varchar(150) DEFAULT NULL COMMENT '用户openid',
// `app_openid` varchar(150) DEFAULT NULL,
// `qrcodeurl` varchar(255) NOT NULL,
// `time_out` int(11) DEFAULT NULL,
// `one_level` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '一级上线id',
// `two_level` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '两级上线id',
// `shop_admin_id` int(11) unsigned NOT NULL DEFAULT '0' COMMENT '关联商家用户id',
// `follow` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '0:未关注 1:已关注',
// `appinfo_code` varchar(150) DEFAULT NULL COMMENT '推送别名',
// `pid` int(11) NOT NULL DEFAULT '0' COMMENT '父级账号id',
// `integral` int(11) NOT NULL DEFAULT '0' COMMENT '积分',
// `unionid` varchar(50) DEFAULT NULL COMMENT '微信唯一标识',
// `inviter` int(11) NOT NULL DEFAULT '0' COMMENT '邀请人',
// `last_login_time` int(11) DEFAULT '0' COMMENT '最近一次登录时间',
// `register_client` varchar(50) DEFAULT NULL COMMENT '注册终端类型',
// `register_type` tinyint(1) NOT NULL DEFAULT '0' COMMENT '注册类型1、手机号注册，2、验证码注册，3、微信注册，4、本机号码一键注册，5、email注册，6、商家端入驻注册',
// `is_cancel` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否注销账号1正常2注销',
// `supplier_id` int(11) NOT NULL DEFAULT '0' COMMENT '供货商id',
// `push_client_id` varchar(255) NOT NULL DEFAULT '',
// `is_member` tinyint(4) DEFAULT '1' COMMENT '是否会员 1是 2否',
// `auth_phone` varchar(20) DEFAULT '' COMMENT '认证手机号',

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'             => 'integer',   // ID
        'shop_id'        => 'integer',   // 关联商家id
        'user_name'      => 'string',    // 用户名
        'email'          => 'string',    // 邮箱
        'auth_phone'     => 'string',    // 认证手机号
        'headimgurl'     => 'string',    // 头像地址
        'password'       => 'string',    // 密码
        'paypwd'         => 'string',    // 支付密码
        'balance'        => 'float',     // 余额
        'integral'       => 'integer',   // 积分
        'phone'          => 'string',    // 手机
        'country_code'   => 'string',    // 国别码
        'sex'            => 'integer',   // 性别
        'birth'          => 'timestamp', // 生日
        'oauth'          => 'integer',   // 第三方登录标识
        'live'           => 'integer',   // 直播权限:1:关闭;2:开启;
        'supplier_id'    => 'integer',   // 供货商id
        'push_client_id' => 'string',    // 推送客户端id
    ];

    protected function setBalanceAttr(?float $value): float
    {
        if ($value < 0) {
            throw new \InvalidArgumentException('balance must be greater than 0');
        }

        return (float)$value;
    }


    /**
     * @param string $password
     * @return string
     */
    protected static function passwordEncrypt(string $password): string
    {
        return md5($password);
    }

    /**
     * 默认密码
     *
     * @return string
     */
    protected static function defaultPassword(): string
    {
        return static::passwordEncrypt(self::DEFAULT_NO_ENCRYPT_PASSWORD);
    }

    /**
     * 获取 邮箱
     *
     * @return string
     */
    public function getEmail(): string
    {
        return (string)$this->getAttr('email');
    }

    /**
     * 检查邮箱是否一致
     *
     * @param string|null $email
     * @return bool
     */
    public function checkEmail(string $email): bool
    {
        return $email === $this->getEmail();
    }

    /**
     * 是否绑定邮箱
     *
     * @return bool
     */
    public function hasBoundEmail(): bool
    {
        return (string)$this->getAttr('email') !== '';
    }

    /**
     * 获取 认证手机号
     *
     * @return string
     */
    public function getAuthPhone(): string
    {
        return (string)$this->getAttr('auth_phone');
    }

    /**
     * 检查邮箱是否一致
     *
     * @param string|null $phone
     * @return bool
     */
    public function checkAuthPhone(string $phone): bool
    {
        return $phone === $this->getAuthPhone();
    }

    /**
     * 是否绑定邮箱
     *
     * @return bool
     */
    public function hasAuthPhone(): bool
    {
        return $this->getAuthPhone() !== '';
    }

    /**
     * 获取 头像地址
     *
     * @return string
     */
    public function getHeadIMGUrl(): string
    {
        return (string)$this->getAttr('headimgurl');
    }

    protected function getPassword(): string
    {
        return (string)$this->getAttr('password');
    }

    /**
     * 是否 设置密码
     *
     * @return bool
     */
    public function hasPassword(): bool
    {
        return !empty($this->getPassword());
    }

    public function checkPassword(string $password): bool
    {
        return $this->getPassword() === self::passwordEncrypt($password);
    }

    /**
     * 是否 默认密码
     * @return bool
     */
    public function isDefaultPassword(): bool
    {
        return $this->getPassword() === self::defaultPassword();
    }

    /**
     * 获取 支付密码
     *
     * @return string
     */
    protected function getPayPassword(): string
    {
        return (string)$this->getAttr('paypwd');
    }

    /**
     * 是否 设置支付密码
     * @return bool
     */
    public function hasPayPassword(): bool
    {
        return !empty($this->getPayPassword());
    }

    /**
     * 检查支付密码
     *
     * @param string $payPassword
     * @return bool
     */
    public function checkPayPassword(string $payPassword): bool
    {
        return $this->getPayPassword() === self::passwordEncrypt($payPassword);
    }

    /**
     * 获取 余额
     *
     * @return float
     */
    public function getBalance(): float
    {
        return (float)$this->getAttr('balance');
    }

    /**
     * 设置 余额
     *
     * @param float $amount
     * @return float
     */
    protected function setBalance(float $amount): void
    {
        if ($amount < 0) {
            throw new \InvalidArgumentException('amount must be greater than 0');
        }
        $this->setAttr('balance', $amount);
    }

    /**
     * 判断余额是否足够
     *
     * @param float $amount 需要判断的金额
     * @return bool 余额是否足够
     */
    public function isBalanceSufficient(float $amount): bool
    {
        return $this->getBalance() >= $amount;
    }

    /**
     * 减少 余额
     *
     * @param float $amount
     * @return void
     * @throws MemberInsufficientBalanceException
     */
    public function decrBalance(float $amount): void
    {
        if ($this->getAttr('balance') < $amount) {
            throw new MemberInsufficientBalanceException($this->getAttr('id'));
        }

        $this->setAttr('balance', $this->getAttr('balance') - $amount);
    }

    /**
     * 增加 余额
     *
     * @param float $amount
     * @return void
     */
    public function incrBalance(float $amount): void
    {
        $this->setAttr('balance', $this->getAttr('balance') + $amount);
    }

    /**
     * 获取 积分
     *
     * @return int
     */
    public function getIntegral(): int
    {
        return (int)$this->getAttr('integral');
    }

    /**
     * 获取 国别码
     *
     * @return string
     */
    public function getCountryCode(): string
    {
        return (string)$this->getAttr('country_code');
    }

    /**
     * 获取 手机号
     * @return string
     */
    public function getPhone(): string
    {
        return (string)$this->getAttr('phone');
    }

    /**
     * 获取 性别
     *
     * @return int
     */
    public function getSex(): int
    {
        return (int)$this->getAttr('sex');
    }

    /**
     * 获取 生日
     *
     * @return string
     */
    public function getBirthDay(): string
    {
        return (string)$this->getAttr('birth');
    }

    /**
     * 获取 第三方登录标识
     *
     * @return int
     */
    public function getOauth(): int
    {
        return (int)$this->getAttr('oauth');
    }

    /**
     * 获取 直播权限
     *
     * @return int
     */
    public function getLive(): int
    {
        return (int)$this->getAttr('live');
    }

    /**
     * 获取 供货商id
     *
     * @return int
     */
    public function getSupplierID(): int
    {
        return (int)$this->getAttr('supplier_id');
    }

    /**
     * 是否有推送客户端id
     *
     * @return bool
     */
    public function hasPushClientID(): bool
    {
        return $this->getPushClientID() !== '';
    }

    /**
     * 获取 推送客户端id
     *
     * @return string
     */
    public function getPushClientID(): string
    {
        return (string)$this->getAttr('push_client_id');
    }
}
