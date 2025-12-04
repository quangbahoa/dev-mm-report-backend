<?php

namespace app\Service;

use think\Db;

class ShopWalletService
{
    public function decBalance($amount, $shop_id, $table, $table_id)
    {
        $shop_wallet = Db::name('shop_wallet')->where('shop_id', $shop_id)->find();
        Db::name('shop_wallet')->where('shop_id', $shop_id)->setDec('total_balance', $amount);
        //优先扣除余额,余额不够扣除佣金
        if ($shop_wallet['balance'] >= $amount) {
            Db::name('shop_wallet')->where('shop_id', $shop_id)->setDec('balance', $amount);
        } else {
            $reduce = $amount - $shop_wallet['balance'];
            Db::name('shop_wallet')->where('shop_id', $shop_id)->update(['balance' => 0]);
            Db::name('shop_wallet')->where('shop_id', $shop_id)->setDec('commission', $reduce);
        }

        $source = $this->getSource($table, -$amount);

        //添加商家余额变更记录
        Db::name('shop_detail')->insert([
            'de_type'      => 2,
            'zc_type'      => 2,
            'price'        => $amount,
            'table'        => $table,
            'table_id'     => $table_id,
            'shop_id'      => $shop_id,
            'wat_id'       => $shop_wallet['id'],
            'before_price' => $shop_wallet['total_balance'],
            'now_price'    => $shop_wallet['total_balance'] - $amount,
            'time'         => time(),
            'source'       => $source,
        ]);
    }

    public function incBalance($amount, $shop_id, $table, $table_id)
    {
        $shop_wallet = Db::name('shop_wallet')->where('shop_id', $shop_id)->find();
        Db::name('shop_wallet')->where('shop_id', $shop_id)->setInc('total_balance', $amount);
        Db::name('shop_wallet')->where('shop_id', $shop_id)->setInc('balance', $amount);

        $source = $this->getSource($table, $amount);

        //添加商家余额变更记录
        Db::name('shop_detail')->insert([
            'de_type'      => 1,
            'zc_type'      => 2,
            'price'        => $amount,
            'table'        => $table,
            'table_id'     => $table_id,
            'shop_id'      => $shop_id,
            'wat_id'       => $shop_wallet['id'],
            'before_price' => $shop_wallet['total_balance'],
            'now_price'    => $shop_wallet['total_balance'] + $amount,
            'time'         => time(),
            'source'       => $source,
        ]);
    }

    public function getSource($table, $amount)
    {
        $source = '';
        if ($table == 'stock_up_order') {
            if ($amount > 0) {
                $source = '囤货回收';
            } else {
                $source = '囤货付款';
            }
        } else if ($table == 'rz_pic') {
            $source = '保证金转移';
        } else if ($table == 'order_after_sale') {
            if ($amount > 0) {
                $source = '售后退款';
            } else {
                $source = '订单退款';
            }
        } else if ($table == 'order_settle') {
            $source = '订单结算';
        }
        return $source;
    }

    public static function getWalletLogOrderNoColumnName($table)
    {
        if ($table == 'order_after_sale') {
            $column = 'as_order_no';
        } else if ($table == 'stock_up_order') {
            $column = 'order_no';
        } else if ($table == 'order_settle') {
            $column = 'order_number';
        } else if ($table == 'rz_pic') {
            $column = '';
        }
        return $column;
    }
}
