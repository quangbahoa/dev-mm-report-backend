<?php

namespace app\api\controller;

use app\Service\MailService;
use think\Db;

class Task extends Common
{
    public function shopManagementDaily()
    {
        $shops            = Db::name('shops')->where('normal', 1)->field('id')->select();
        $today_start_time = strtotime(date('Y-m-d'));
        foreach ($shops as $shop) {
            //新增订单数
            $new_order = Db::name('order')
                ->where(['shop_id' => $shop['id'], 'state' => 1, 'shouhou' => 0])
                ->where('pay_time', '>=', $today_start_time)
                ->count();

            //已支付，未发货
            $pending_order = Db::name('order')
                ->where(['shop_id' => $shop['id'], 'state' => 1, 'fh_status' => 0])
                ->count();

            //已支付，已发货，未签收
            $delivery_order = Db::name('order')
                ->where(['shop_id' => $shop['id'], 'state' => 1, 'fh_status' => 1, 'order_status' => 0])
                ->count();

            //待处理售后
            $pending_apply = Db::name('th_apply')
                ->where(['shop_id' => $shop['id'], 'apply_status' => 0])
                ->count();

            $user = Db::name('member')->where('shop_id', $shop['id'])->find();
            MailService::shopOperationReport($user, $new_order, $pending_order, $delivery_order, $pending_apply);
        }
    }
}