<?php
namespace app\admin\model;
use think\Model;

class BalanceRecord extends Model{

    //状态
    const STATUS_SR = 1;
    const STATUS_ZC = 2;
    public static $STATUS = [
        self::STATUS_SR => '收入',
        self::STATUS_ZC => '支出',
    ];

    //类型
    const TYPE_YJ = 1;
    const TYPE_TK = 2;
    const TYPE_XF = 3;
    const TYPE_TX = 4;
    const TYPE_HT = 5;
    public static $TYPE = [
        self::TYPE_YJ => '佣金',
        self::TYPE_TK => '退款',
        self::TYPE_XF => '消费',
        self::TYPE_TX => '提现',
        self::TYPE_HT => '后台',
    ];

    public function member(){
        return $this->belongsTo('Member','uid');
    }
}