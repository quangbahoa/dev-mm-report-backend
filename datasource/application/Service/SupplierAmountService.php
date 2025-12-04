<?php

namespace app\Service;

use think\Db;

class SupplierAmountService
{
    public static function storeAmountLog($amount, $source = '', $user_id = 0, $type = 'recharge')
    {
        $time = date('Y-m-d H:i:s');
        $data = [
            'user_id'    => $user_id,
            'amount'     => $amount,
            'source'     => $source,
            'type'       => $type,
            'created_at' => $time,
        ];
        Db::name('supplier_amount_log')->insert($data);
    }
}
