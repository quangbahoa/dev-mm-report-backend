<?php

namespace app\shopapi\controller;

use think\Db;
use function app\internal\moneyFormatAmounts;

class DistributeOrder extends Common
{

    public function lst()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_id = $tokenRes['shop_id'];
        }
        $shop_id_invite = Db::name('shop_recommend')->where(['pid' => $shop_id])->column('shop_id');
        $filter         = input('filter');
        if (!$filter || !in_array($filter, [1, 2, 3, 4, 5, 6, 10])) {
            $filter = 10;
        }

        $where = $where_or = "";
        switch ($filter) {
            //已结算
            case 1:
                $where = ['a.shop_id' => ['in', $shop_id_invite], 'a.is_commission' => 1];
                break;
            //未结算
            case 2:
                $where    = ['a.shop_id' => ['in', $shop_id_invite], 'a.state' => 1, 'a.is_commission' => 0];
                $where_or = "(a.shouhou = 0 and a.order_status <> 3) or (a.shouhou=1 and d.apply_status=3)";
                break;
            //无效
            case 3:
                $where    = ['a.shop_id' => ['in', $shop_id_invite]];
                $where_or = "a.state=0 or a.order_status=3 or (a.shouhou=1 and d.apply_status<>3)";
                break;
            //全部
            case 10:
                $where = ['a.shop_id' => ['in', $shop_id_invite]];
                break;
        }

        $keyword = input('keyword') ? input('keyword') : '';
        if ($keyword) {
            $where['a.ordernumber'] = ['like', '%' . $keyword . '%'];
        }

        $start = input('start') ? input('start') : '';
        if ($start) {
            $start              = strtotime($start . ' 00:00:00');
            $where['a.addtime'] = ['>', $start];
        }
        $end = input('end') ? input('end') : '';
        if ($end) {
            $end                = strtotime($end . ' 23:59:59');
            $where['a.addtime'] = ['<', $end];
        }
        if ($start && $end) {
            $where['a.addtime'] = ['between', [$start, $end]];
        }
        $profit_rate = Db::name('shop_commission')->order('profit_rate desc')->value('profit_rate');
        $list        = Db::name('order')->alias('a')
            ->field('a.*,b.user_name,b.phone,c.shop_name,d.apply_status')
            ->join('sp_member b', 'a.user_id = b.id', 'LEFT')
            ->join('sp_shops c', 'a.shop_id = c.id')
            ->join('sp_th_apply d', 'a.id = d.order_id', 'LEFT')
            ->where($where)
            ->where($where_or)
            ->order('a.addtime desc')
            ->paginate(25)
            ->each(function ($item, $key) use ($profit_rate) {
                if ($item['is_commission'] == 1) {
                    $item['filter'] = 1;
                } elseif ($item['is_commission'] == 0 && $item['state'] == 1 && (($item['shouhou'] == 0 && $item['order_status'] != 3) || ($item['shouhou'] == 1 && $item['apply_status'] == 3))) {
                    $item['filter'] = 2;
                } else {
                    $item['filter'] = 3;
                }
                $item['profit_rate']   = $profit_rate;
                $item['profit_amount'] = $profit_rate * $item['total_price'];
                if ($item['finish_time'] > 0){
                    $item['finish_time'] = date('Y-m-d H:i:s', $item['finish_time'] + 86400);
                }else{
                    $item['finish_time'] = '';
                }
                $item['addtime'] = date('Y-m-d H:i:s', $item['addtime']);

                // 金额格式化
                $item = array_merge($item, moneyFormatAmounts(
                    array_intersect_key($item, array_flip(['profit_amount', 'fine', 'invite_profit_amount']))
                ));

                return $item;
            });
        datamsg(200, '获取订单信息成功', $list);
    }
}
