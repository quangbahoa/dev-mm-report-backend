<?php

namespace app\Service;

use think\Db;

class UserWalletService
{
    public function decBalance($amount, $shop_id, $table, $table_id)
    {
        $user = Db::name('user')->where('shop_id', $shop_id)->find();
        //减少余额
        Db::name('user')->where('shop_id', $shop_id)->setDec('balance', $amount);
        //添加进货平台余额变更记录
        Db::name('user_balance')->insert([
            'uid'         => $user['id'],
            'amount'      => $amount,
            'old_balance' => $user['balance'],
            'new_balance' => $user['balance'] - $amount,
            'status'      => 2,
            'type'        => 7,
            'table'       => $table,
            'table_id'    => $table_id,
            'create_time' => time(),
        ]);
    }
}
