<?php

namespace app\supplieradmin\controller;

use app\Service\GoodsDiscountService;
use think\Db;

class StockUpOrder extends Common
{
    public function lst()
    {
        $where     = [];
        $start     = input('start/s', '');
        $end       = input('end/s', '');
        $goods_id  = input('goods_id');
        $shop_id   = input('shop_id');
        $shop_name = input('shop_name');

        if ($start !== '') {
            $where['order.pay_time'][] = ['>=', strtotime($start)];
        }

        if ($end !== '') {
            $where['order.pay_time'][] = ['<', strtotime($end)];
        }

        if ($goods_id != '') {
            $where['order.goods_id'] = ['=', $goods_id];
        }

        if ($shop_id != '') {
            $where['order.shop_id'] = ['=', $shop_id];
        }

        if ($shop_name != '') {
            $shop_id = Db::name('shops')->where('shop_name', 'like', '%' . $shop_name . '%')->value('id');
            if ($shop_id != null) {
                $where['order.shop_id'] = ['=', $shop_id];
            }
        }

        $field = [
            'order.*',
            'goods.goods_name',
            'shop.shop_name',
        ];
        $list  = Db::name('stock_up_order')->alias('order')
            ->join('sp_goods goods', 'order.goods_id = goods.id', 'LEFT')
            ->join('sp_shops shop', 'order.shop_id = shop.id', 'LEFT')
            ->field(implode(',', $field))
            ->where('order_status', 2)
            ->where($where)
            ->order('order.id desc')
            ->paginate(25, false, ['query' => request()->param()])
            ->each(function ($item) {
                $item['stock'] = Db::name('shop_stock')->alias('stock')
                    ->join('sp_goods_option option', 'option.id = stock.option_id', 'LEFT')
                    ->field('stock.id,stock.stock,stock.total,IFNULL(option.title, "' . GoodsDiscountService::getOptionDefaultName() . '") as title')
                    ->where('order_id', $item['id'])->select();

                return $item;
            });

        $this->assign('pnum', input('page/d', 1));
        $this->assign('page', $list->render());// 赋值分页输出
        $this->assign('list', $list);          // 赋值数据集
        $this->assign('query', request()->param());
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }

    public function info()
    {
        $id   = input('id');
        $info = Db::name('shop_stock')->alias('stock')
            ->join('sp_goods_option option', 'option.id = stock.option_id', 'LEFT')
            ->field('stock.id,stock.stock,stock.total,IFNULL(option.title, "' . GoodsDiscountService::getOptionDefaultName() . '") as title')
            ->where('stock.order_id', $id)
            ->select();

        $ids = array_column($info, 'id');

        $logs = Db::name('shop_stock_log')->alias('log')
            ->join('sp_goods_option option', 'option.id = log.option_id', 'LEFT')
            ->field('log.*, IFNULL(option.title, "' . GoodsDiscountService::getOptionDefaultName() . '") as title')
            ->whereIn('stock_id', $ids)->order('id desc')->paginate(20)
            ->each(function ($item) {
                $item['source'] = lang($item['source']);
                return $item;
            });

        $this->assign([
            'info' => $info,
            'logs' => $logs,
            'page' => $logs->render(),
        ]);
        return $this->fetch();
    }

    public function order_list()
    {
        $where      = [];
        $start      = input('start/s', '');
        $end        = input('end/s', '');
        $goods_id   = input('goods_id');
        $order_id   = input('order_id');
        $shop_id    = input('shop_id');
        $goods_name = input('goods_name');
        $pnum       = input('page/d', 1);

        if ($start !== '') {
            $where['order.pay_time'][] = ['>=', strtotime($start)];
        }

        if ($end !== '') {
            $where['order.pay_time'][] = ['<', strtotime($end)];
        }

        if ($goods_id != '') {
            $where['order.goods_id'] = ['=', $goods_id];
        }

        if ($order_id != '') {
            $where['order.id'] = ['=', $order_id];
        }

        if ($shop_id != '') {
            $where['order.shop_id'] = ['=', $shop_id];
        }
        if ($goods_name != '') {
            $goods_id = Db::name('goods')->where('goods_name', 'like', '%' . $goods_name . '%')->value('id');
            if ($goods_id != null) {
                $where['order.goods_id'] = ['=', $goods_id];
            }
        }


        $field = [
            'order.*',
            'goods.goods_name',
            'goods.thumb_url',
            'shop.shop_name',
        ];

        $list = Db::name('stock_up_order')->alias('order')
            ->join('sp_shops shop', 'order.shop_id = shop.id', 'LEFT')
            ->join('sp_goods goods', 'order.goods_id = goods.id', 'LEFT')
            ->where('order_status', 2)
            ->where($where)
            ->field(implode(',', $field))
            ->order('id desc')
            ->paginate()
            ->each(function ($item) {
                $item['stock_info'] = json_decode($item['stock_info'], true);
                foreach ($item['stock_info'] as &$v) {
                    $v['title'] = $v['option_id'] == 0
                        ? GoodsDiscountService::getOptionDefaultName()
                        : Db::name('goods_option')->where('id', $v['option_id'])->value('title');
                }
//                $item['total_amount'] = number_format($item['total_amount']);
//                $item['original_amount'] = number_format($item['original_amount']);

                return $item;
            });

        $this->assign([
            'list'  => $list,
            'pnum'  => $pnum,
            'query' => request()->param(),
            'page'  => $list->render(),
        ]);


        return $this->fetch();
    }
}
