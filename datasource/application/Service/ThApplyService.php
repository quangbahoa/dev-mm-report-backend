<?php

namespace app\Service;

use think\Db;

class ThApplyService
{
    /**
     * 查找退换申请信息
     */
    public static function findApply($th_id, $shop_id)
    {
        return Db::name('th_apply')->where(function ($query) use ($th_id, $shop_id) {
            $query->where('id', $th_id)
                ->where('shop_id', $shop_id)
                ->where('status', 2)
                ->where('apply_status', 1)
                ->where('shoptui_timeout', 'gt', time());
        })->whereOr(function ($query) use ($th_id, $shop_id) {
            $query->where('id', $th_id)
                ->where('shop_id', $shop_id)
                ->where('status', 2)
                ->where('apply_status', 1)
                ->where('dcfh_status', 1)
                ->where('sh_status', 1)
                ->where('shoptui_timeout', 'gt', time());
        })->find();
    }

    /**
     * 更新退换申请状态
     */
    public static function updateApplyStatus($th_id, $orgoods_id, $order_id)
    {
        Db::name('th_apply')->update([
            'apply_status' => 3,
            'com_time'     => time(),
            'id'           => $th_id,
        ]);

        $otherGoods = Db::name('order_goods')
            ->where('id', 'neq', $orgoods_id)
            ->where('order_id', $order_id)
            ->where('th_status', 'in', '0,1,2,3,5,6,7,8')
            ->find();

        Db::name('order_goods')->update([
            'th_status' => 4,
            'id'        => $orgoods_id,
        ]);

        return $otherGoods;
    }

    /**
     * 更新订单状态
     */
    public static function updateOrderStatus($applys, $ordouts)
    {
        $orders = Db::name('order')->where('id', $applys['order_id'])->find();

        if (!$orders) {
            return;
        }

        if (self::isAllItemsReturned($applys['order_id'], $applys['orgoods_id'])) {
            Db::name('order')->where('id', $applys['order_id'])->update([
                'order_status' => 2,
                'shouhou'      => 0,
                'can_time'     => time(),
            ]);
        } else {
            self::updateShouhouStatus($applys['order_id'], $ordouts);
        }
    }

    /**
     * 更新售后状态
     */
    public static function updateShouhouStatus($order_id, $ordouts)
    {
        $zdsh_time = time() + $ordouts['zdqr_sh_time'] * 24 * 3600;
        Db::name('order')->where('id', $order_id)->update([
            'shouhou'   => 0,
            'zdsh_time' => $zdsh_time,
        ]);
    }

    /**
     * 检查是否所有商品都退货
     */
    public static function isAllItemsReturned($order_id, $orgoods_id)
    {
        $ordergoodres = Db::name('order_goods')
            ->where('id', 'neq', $orgoods_id)
            ->where('order_id', $order_id)
            ->where('th_status', 'in', '1,2,3,5,6,7')
            ->find();

        return !$ordergoodres;
    }

    /**
     * 检查是否不是余额支付
     */
    public static function isNonBalancePayment($order_id)
    {
        $order = Db::name('order')->where('id', $order_id)->find();
        return $order['zf_type'] != 3;
    }

    /**
     * 处理用户钱包退款
     */
    public static function handleWalletRefund($applys, $th_id)
    {
        $orders     = Db::name('order')->where('id', $applys['order_id'])->find();
        $memberInfo = Db::name('member')->where(['id' => $orders['user_id']])->find();

        Db::name('balance_record')->insert([
            'create_time' => time(),
            'uid'         => $memberInfo['id'],
            'amount'      => $orders['total_price'],
            'old_balance' => $memberInfo['balance'],
            'new_balance' => $memberInfo['balance'] + $orders['total_price'],
            'status'      => 1,
            'type'        => 2,
            'table'       => 'th_apply',
            'table_id'    => $th_id,
        ]);

        Db::name('member')->where(['id' => $orders['user_id']])->update([
            'balance' => $memberInfo['balance'] + $orders['total_price'],
        ]);
    }


    //商家退款
    public static function handleSellerWalletRefund($shop_id, $order_id, $th_id)
    {
        $shop_wallet    = Db::name('shop_wallet')->where(['shop_id' => $shop_id])->find();
        $order_purchase = Db::name('order_purchase')->where(['shop_id' => $shop_id, 'order_id' => $order_id])->find();
        $shop_detail    = Db::name('shop_detail')->where(['shop_id' => $shop_id, 'zc_type' => 2, 'table' => 'order_purchase', 'table_id' => $order_purchase['id']])->find();
        if ($shop_detail) {
            Db::name('shop_detail')->insert([
                'time'         => time(),
                'de_type'      => 1,
                'sr_type'      => 3,
                'price'        => $shop_detail['price'],
                'table'        => 'th_apply',
                'table_id'     => $th_id,
                'shop_id'      => $shop_id,
                'wat_id'       => $shop_wallet['id'],
                'before_price' => $shop_wallet['total_balance'],
                'now_price'    => $shop_wallet['total_balance'] + $shop_detail['price'],

            ]);
            Db::name('shop_wallet')->where(['id' => $shop_wallet['id']])->update([
                'total_balance' => $shop_wallet['total_balance'] + $shop_detail['price'],
                'balance'       => $shop_wallet['balance'] + $shop_detail['price'],
            ]);
        }

        //将订单采购金额退还到采购平台账户余额
        $userInfo     = Db::name('user')->where(['shop_id' => $shop_id])->find();
        $user_balance = Db::name('user_balance')
            ->where([
                'uid'      => $userInfo['id'],
                'status'   => 2,
                'type'     => 7,
                'table'    => 'order_purchase',
                'table_id' => $order_purchase['id'],
            ])
            ->find();
        if ($user_balance) {
            Db::name('user_balance')->insert([
                'uid'         => $userInfo['id'],
                'amount'      => $user_balance['amount'],
                'old_balance' => $userInfo['balance'],
                'new_balance' => $userInfo['balance'] + $user_balance['amount'],
                'status'      => 1,
                'type'        => 2,
                'table'       => 'th_apply',
                'table_id'    => $th_id,
                'create_time' => time(),

            ]);
            Db::name('user')->where(['id' => $userInfo['id']])->update([
                'balance' => $userInfo['balance'] + $user_balance['amount'],
            ]);
        }
    }


    /**
     * 获取商家售后地址
     *
     * @param $order_id
     * @param $shop_id
     * @return array|bool|\PDOStatement|string|\think\Model|null
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function getAfterSalesAddress($order_id, $shop_id)
    {
        $order = Db::name('order')->where(['id' => $order_id])->find();
        if ($order['supplier_id'] == 0) {
            $shop_shdz = Db::name('shop_shdz')->where('shop_id', 0)->find();
        } else {
            $shop_shdz = Db::name('shop_shdz')->where(['shop_id' => $shop_id])->find();
        }
        return $shop_shdz;
    }

    /**
     * 获取售后类型文字
     *
     * @param $status
     * @return string
     */
    public static function getStatusText($status)
    {
        $arr = [
            1 => 'Chỉ hoàn tiền',
            2 => 'Hoàn trả hàng hoặc hoàn tiền'
        ];
        return $arr[$status];
    }
}
