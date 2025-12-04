<?php

namespace app\api\model;

class BankCard extends \app\internal\model\BankCard
{
    protected $autoWriteTimestamp = true;
    protected $updateTime         = false;

    public function getBankCardInfo($userId, $card_id)
    {
        return $this->where('user_id', $userId)->where('id', $card_id)->field('id,card_number,name,card_number,bank_name')->find();
    }

    public function getBankCardList($userId)
    {
        return $this->where('user_id', $userId)->field('id,card_number,name,bank_name')->select();
    }

    public function getBackCardCount($userId)
    {
        return $this->where('user_id', $userId)->count();
    }
}
