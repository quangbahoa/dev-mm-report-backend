<?php

namespace app\Service;

use think\Db;

class FlashSaleService
{
    public static function checkGoodsCanBuy($place_id, $goods_id, $user_id, $num)
    {
        $place_goods = Db::connect(BranchService::getsaleDatabaseconfig())
            ->name('place_goods')
            ->where('goods_id', $goods_id)
            ->where('place_id', $place_id)
            ->find();
        if ($place_goods == null) {
            throw new \RuntimeException('商品已下架或不存在');
        }
        if ($place_goods['r_stock'] < $num) {
            throw new \RuntimeException('商品库存不足');
        }
        $place = Db::connect(BranchService::getsaleDatabaseconfig())
            ->name('place')
            ->where('id', $place_id)
            ->find();
        if ($place == null) {
            throw new \RuntimeException('暂无活动');
        }
        if (time() < strtotime($place['start_time']) || time() >= strtotime($place['end_time'])) {
            throw new \RuntimeException('当前不在活动时间内');
        }
        $list      = Db::connect(BranchService::getsaleDatabaseconfig())
            ->name('user_impose')
            ->where('goods_id', $goods_id)
            ->where('place_id', $place_id)
            ->where('user_id', $user_id)
            ->select();
        $total_num = 0;
        foreach ($list as $item) {
            $order_zong = Db::name('order_zong')
                ->where('id', $item['zong_id'])
                ->where('state', '<>', 2)
                ->find();
            if ($order_zong) {
                $total_num += $item['num'];
            }
        }
        if (($total_num + $num) > $place_goods['pl_num']) {
            throw new \RuntimeException('Một tài khoản duy nhất hàng hóa hiện tại lên đến số lượng mua ' . $place_goods['pl_num']);
        }
    }

    public static function orderCancel($order_zong_id)
    {
        $user_impose = Db::connect(BranchService::getsaleDatabaseconfig())
            ->name('user_impose')
            ->where('zong_id', $order_zong_id)
            ->find();
        //判断有没有操作过
        if ($user_impose != null && $user_impose['status'] != 3) {
            Db::connect(BranchService::getsaleDatabaseconfig())
                ->name('user_impose')
                ->where('id', $user_impose['id'])
                ->update(['status' => 3]);
            Db::connect(BranchService::getsaleDatabaseconfig())
                ->name('place_goods')
                ->where('id', $user_impose['place_goods_id'])
                ->setInc('r_stock', $user_impose['num']);
        }
    }
}
