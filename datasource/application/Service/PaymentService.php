<?php

namespace app\Service;

use think\Db;

class PaymentService
{
    const STATUS_PENDING = 2;
    const STATUS_PAID    = 1;

    const PAYMENT_TYPES = [
        'order'          => 'Shopping in Muamau',
        'order_zong'          => 'Shopping in Muamau',
        'stock_up_order' => 'Pay for stocking',
    ];


    public static function createPayment($data)
    {
        $data = array_merge($data, [
            'status'     => self::STATUS_PENDING,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return Db::name('payment_log')->insert($data);
    }

    public static function paySuccess($id, $pay_time)
    {
        Db::name('payment_log')->where('id', $id)->update([
            'status'   => self::STATUS_PAID,
            'pay_time' => date('Y-m-d H:i:s', $pay_time),
        ]);
    }

    public static function getOrderNo($prefix = 'C')
    {
        return $prefix . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
    }
}
