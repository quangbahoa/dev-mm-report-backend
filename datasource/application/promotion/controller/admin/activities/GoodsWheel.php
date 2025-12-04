<?php
declare(strict_types=1);

namespace app\promotion\controller\admin\activities;

use app\admin\controller\Common;
use app\admin\model\Shops;
use app\promotion\model\activity\goodsWheel\Goods;
use app\promotion\model\ChannelPromotion;
use app\promotion\model\Coupon;

final class GoodsWheel extends Common
{
    public function index()
    {
        $list = \app\promotion\model\activity\goodsWheel\GoodsWheel::order('id', 'desc')
            ->paginate(25);

        // 获取优惠券信息
        $coupons = Coupon::all(array_unique(array_column($list->items(), 'coupon_id')));
        // 获取店铺信息
        $shops = Shops::all(array_unique(array_column($coupons, 'shop_id')));

        return $this->fetch('index', [
            'list'      => $list,
            'getCoupon' => (function () use ($coupons) {
                $index = array_combine(array_column($coupons, 'id'), $coupons);
                return fn(int $id) => $index[$id] ?? null;
            })(),
            'getShop'   => (function () use ($shops) {
                $index = array_combine(array_column($shops, 'id'), $shops);
                return fn(int $id) => $index[$id] ?? null;
            })
        ]);
    }

    public function create()
    {
        return $this->fetch();
    }

    public function store()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式不允许');
        }

        $name           = input('post.name/s', '', 'trim');
        $couponID       = input('post.coupon_id/d', 0);
        $goodsList      = input('post.goods_list/a');
        $virtualCoupons = input('post.virtual_coupons/a');

        if ($name === '') {
            return json(['status' => 0, 'mess' => '请输入活动名称']);
        }
        if (\app\promotion\model\activity\goodsWheel\GoodsWheel::nameExists($name)) {
            return json(['status' => 0, 'mess' => '活动名称已存在']);
        }

        if ($couponID === 0) {
            return json(['status' => 0, 'mess' => '请选择优惠券']);
        }

        if (count($goodsList) === 0) {
            return json(['status' => 0, 'mess' => '请添加商品']);
        }

        try {
            $goodsList = array_map(function ($item) {
                return new Goods(
                    isset($item['pic']) ? (string)$item['pic'] : '',
                    isset($item['original_price']) ? (int)$item['original_price'] : 0,
                    isset($item['discount_price']) ? (int)$item['discount_price'] : 0
                );
            }, $goodsList);
        } catch (\Exception $e) {
            return json(['status' => 0, 'mess' => $e->getMessage()]);
        }

        if (count($virtualCoupons) !== \app\promotion\model\activity\goodsWheel\GoodsWheel::VIRTUAL_COUPON_NUM) {
            return json(['status' => 0, 'mess' => '请添加5个虚拟优惠券']);
        }

        try {
            $virtualCoupons = array_values(
                array_map(function ($item) {
                    return new \app\promotion\model\activity\goodsWheel\VirtualCoupon(
                        isset($item['needs_price']) ? (int)$item['needs_price'] : '',
                        isset($item['discount_price']) ? (int)$item['discount_price'] : 0
                    );
                }, $virtualCoupons)
            );
        } catch (\Exception $e) {
            return json(['status' => 0, 'mess' => $e->getMessage()]);
        }

        $goodsWheel                  = new \app\promotion\model\activity\goodsWheel\GoodsWheel();
        $goodsWheel->name            = $name;
        $goodsWheel->coupon_id       = $couponID;
        $goodsWheel->goods_list      = $goodsList;
        $goodsWheel->virtual_coupons = $virtualCoupons;
        $goodsWheel->save();

        return json(['status' => 1, 'mess' => '添加成功']);
    }

    public function edit(int $id)
    {
        $goodsWheel = \app\promotion\model\activity\goodsWheel\GoodsWheel::get($id);
        if (!$goodsWheel) {
            $this->error('找不到相关信息');
        }

        // 获取优惠券信息
        $coupon = Coupon::find($goodsWheel->coupon_id);
        // 获取店铺信息
        $couponShop = $coupon ? Shops::get($coupon->shop_id) : null;

        return $this->fetch('', compact('goodsWheel', 'coupon', 'couponShop'));
    }

    public function update(int $id)
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式不允许');
        }

        $goodsWheel = \app\promotion\model\activity\goodsWheel\GoodsWheel::get($id);
        if (!$goodsWheel) {
            $this->error('找不到相关信息');
        }

        $name           = input('post.name/s', '', 'trim');
        $couponID       = input('post.coupon_id/d', 0);
        $goodsList      = input('post.goods_list/a');
        $virtualCoupons = input('post.virtual_coupons/a');

        if ($name === '') {
            return json(['status' => 0, 'mess' => '请输入活动名称']);
        }
        if ($goodsWheel->name !== $name && \app\promotion\model\activity\goodsWheel\GoodsWheel::nameExists($name)) {
            return json(['status' => 0, 'mess' => '活动名称已存在']);
        }

        if ($couponID === 0) {
            return json(['status' => 0, 'mess' => '请选择优惠券']);
        }

        if (count($goodsList) === 0) {
            return json(['status' => 0, 'mess' => '请添加商品']);
        }

        try {
            $goodsList = array_map(function ($item) {
                return new Goods(
                    isset($item['pic']) ? (string)$item['pic'] : '',
                    isset($item['original_price']) ? (int)$item['original_price'] : 0,
                    isset($item['discount_price']) ? (int)$item['discount_price'] : 0
                );
            }, $goodsList);
        } catch (\Exception $e) {
            return json(['status' => 0, 'mess' => $e->getMessage()]);
        }

        if (count($virtualCoupons) !== \app\promotion\model\activity\goodsWheel\GoodsWheel::VIRTUAL_COUPON_NUM) {
            return json(['status' => 0, 'mess' => '请添加5个虚拟优惠券']);
        }

        try {
            $virtualCoupons = array_map(function ($item) {
                return new \app\promotion\model\activity\goodsWheel\VirtualCoupon(
                    isset($item['needs_price']) ? (int)$item['needs_price'] : '',
                    isset($item['discount_price']) ? (int)$item['discount_price'] : 0
                );
            }, $virtualCoupons);
        } catch (\Exception $e) {
            return json(['status' => 0, 'mess' => $e->getMessage()]);
        }

        $goodsWheel->name            = $name;
        $goodsWheel->coupon_id       = $couponID;
        $goodsWheel->goods_list      = $goodsList;
        $goodsWheel->virtual_coupons = $virtualCoupons;
        $goodsWheel->save();

        return json(['status' => 1, 'mess' => '修改成功']);
    }

    public function selectCoupon()
    {
        $list = \app\promotion\model\Coupon::scope('valid')
            ->order('id', 'desc')
            ->paginate(25);

        // 获取店铺信息
        $shops   = Shops::all(array_unique(array_column($list->items(), 'shop_id')));
        $getShop = (function () use ($shops) {
            $index = array_combine(array_column($shops, 'id'), $shops);
            return fn(int $id) => $index[$id] ?? null;
        })();

        return $this->fetch('', compact('list', 'getShop'));
    }

    public function channelPromotion(int $id)
    {
        $goodsWheel = \app\promotion\model\activity\goodsWheel\GoodsWheel::get($id);
        if (!$goodsWheel) {
            $this->error('找不到相关信息');
        }

        $title = lang('商品转盘落地页') . "-{$goodsWheel->name}-渠道推广";

        $channelPromotions = ChannelPromotion::all(function($query) use($goodsWheel) {
            $query->where('activity_type', ChannelPromotion::ACTIVITY_TYPE_GOODS_WHEEL)
                ->where('activity_id', $goodsWheel->id)
                ->order('id', 'asc');
        });

        return $this->fetch(
            '/admin/activities/channel_promotion',
            [
                'title'             => $title,
                'activityType'      => ChannelPromotion::ACTIVITY_TYPE_GOODS_WHEEL,
                'activityID'        => $goodsWheel->id,
                'channelPromotions' => $channelPromotions,
            ]
        );
    }

    public function delete(int $id)
    {
        $goodsWheel = \app\promotion\model\activity\goodsWheel\GoodsWheel::get($id);
        if (!$goodsWheel) {
            $this->error('找不到相关信息');
        }

        $goodsWheel->delete();
        return json(['status' => 1, 'mess' => '删除成功']);
    }
}