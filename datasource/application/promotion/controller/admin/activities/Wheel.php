<?php
declare(strict_types=1);

namespace app\promotion\controller\admin\activities;

use app\admin\controller\Common;
use app\admin\model\Shops;
use app\promotion\model\ChannelPromotion;
use app\promotion\model\Coupon;
use app\promotion\validate\admin\activities\wheel\Save;

final class Wheel extends Common
{
    public function index()
    {
        $list = \app\promotion\model\activity\Wheel::order('id', 'desc')->paginate(25);

        // 获取优惠券信息
        $coupons = Coupon::all(array_unique(array_merge(...array_column($list->items(), 'coupon_ids'))));
        // 获取优惠券信息 方法
        $getCoupon = (function () use ($coupons) {
            $index = array_combine(array_column($coupons, 'id'), $coupons);
            return fn(int $id) => $index[$id] ?? null;
        })();

        // 获取店铺信息
        $shops = Shops::all(array_unique(array_column($coupons, 'shop_id')));
        // 获取店铺信息 方法
        $getShop = (function () use ($shops) {
            $index = array_combine(array_column($shops, 'id'), $shops);
            return fn(int $id) => $index[$id] ?? null;
        })();

        return $this->fetch('index', compact('list', 'getCoupon', 'getShop'));
    }

    public function create()
    {
        return $this->fetch('');
    }

    public function store()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式不允许');
        }

        $validate = new Save();
        if (!$validate->check(input('post.'))) {
            return json(['status' => 0, 'mess' => $validate->getError()]);
        }
        unset($validate);

        if (\app\promotion\model\activity\Wheel::nameExists(input('post.name/s'))) {
            return json(['status' => 0, 'mess' => '活动名称已存在']);
        }

        $wheel              = new \app\promotion\model\activity\Wheel();
        $wheel->name        = input('post.name/s');
        $wheel->description = input('post.description/s');
        $wheel->coupon_ids  = input('post.coupon_ids/a');
        $wheel->save();

        return json(['status' => 1, 'mess' => '添加成功']);
    }

    public function edit(int $id)
    {
        $wheel = \app\promotion\model\activity\Wheel::get($id);
        if (!$wheel) {
            $this->error('找不到相关信息');
        }

        // 获取优惠券信息
        $coupons = Coupon::all($wheel->coupon_ids);
        // 获取优惠券信息 方法
        $getCoupon = (function () use ($coupons) {
            $index = array_combine(array_column($coupons, 'id'), $coupons);
            return fn(int $id) => $index[$id] ?? null;
        })();

        // 获取店铺信息
        $shops   = Shops::all(array_unique(array_column($coupons, 'shop_id')));
        $getShop = (function () use ($shops) {
            $index = array_combine(array_column($shops, 'id'), $shops);
            return fn(int $id) => $index[$id] ?? null;
        })();

        return $this->fetch('', compact('wheel', 'getCoupon', 'getShop'));
    }

    public function update(int $id)
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式不允许');
        }

        $wheel = \app\promotion\model\activity\Wheel::get($id);
        if (!$wheel) {
            return json(['status' => 0, 'mess' => '找不到相关信息']);
        }

        $validate = new Save();
        if (!$validate->check(input('post.'))) {
            return json(['status' => 0, 'mess' => $validate->getError()]);
        }
        unset($validate);

        if ($wheel->name !== input('post.name/s') && \app\promotion\model\activity\Wheel::nameExists(input('post.name/s'))) {
            return json(['status' => 0, 'mess' => '活动名称已存在']);
        }

        $wheel->name        = input('post.name/s');
        $wheel->description = input('post.description/s');
        $wheel->coupon_ids  = input('post.coupon_ids/a');
        $wheel->save();
        return json(['status' => 1, 'mess' => '修改成功']);
    }

    public function selectCoupons()
    {
        $list = Coupon::scope('valid')->order('id', 'desc')->select();

        // 获取店铺信息
        $shops   = Shops::all(array_unique(array_column($list, 'shop_id')));
        $getShop = (function () use ($shops) {
            $index = array_combine(array_column($shops, 'id'), $shops);
            return fn(int $id) => $index[$id] ?? null;
        })();

        return $this->fetch('', compact('list', 'getShop'));
    }

    public function channelPromotion(int $id)
    {
        $wheel = \app\promotion\model\activity\Wheel::get($id);
        if (!$wheel) {
            $this->error('找不到相关信息');
        }

        $title = "转盘活动-{$wheel->name}-渠道推广";

        $channelPromotions = ChannelPromotion::all(function ($query) use($wheel) {
            $query->where('activity_type', ChannelPromotion::ACTIVITY_TYPE_WHEEL)
                ->where('activity_id', $wheel->id)
                ->order('id', 'asc');

        });

        return $this->fetch(
            '/admin/activities/channel_promotion',
            [
                'title'             => $title,
                'activityType'      => ChannelPromotion::ACTIVITY_TYPE_WHEEL,
                'activityID'        => $wheel->id,
                'channelPromotions' => $channelPromotions,
            ]
        );
    }

    public function delete(int $id)
    {
        $wheel = \app\promotion\model\activity\Wheel::get($id);
        if (!$wheel) {
            return json(['status' => 0, 'mess' => '找不到相关信息']);
        }

        $wheel->delete();
        return json(['status' => 1, 'mess' => '删除成功']);
    }
}