<?php

namespace app\api\model;

class Withdraw extends \app\internal\model\Withdraw
{
    protected $insert = ['tx_number', 'type' => 1, 'pay_type' => 1];

    protected function initialize()
    {
        parent::initialize();
        $this->insert = array_merge($this->insert, ['checked' => self::CHECKED_WAIT, 'complete' => self::COMPLETE_WAIT]);
    }

    // 获取当月提现次数
    public function getMonthWithdrawCount($userId, $type)
    {
        return $this->where(['user_id' => $userId, 'type' => $type])->where('checked', '<>', 2)->where('complete', '<>', 2)->whereTime('create_time', 'm')->count();
    }
}
