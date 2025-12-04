<?php

namespace app\api\controller;

use app\api\model\MemberCoupon;
use app\internal\model\Exceptions\CouponNumNotEnoughException;
use app\internal\model\Exceptions\MemberCouponUserAlreadyReceivedCouponException;
use think\Db;
use think\Log;
use function app\internal\moneyFormatAmounts;

class Coupon extends Common
{

    /**
     * 领券中心优惠券列表信息接口
     * @param $page , 页码数
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function couponlst()
    {

        $tokenRes = $this->checkToken(input('post.token') ? 1 : 0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $userID = $tokenRes['user_id'] ?: null;

        $perPage  = max((int)input('post.page'), 1);
        $pageSize = min(max((int)input('post.page_size', 10), 1), 100);

        $query = \app\api\model\Coupon::newModelQuery()
            ->whereByShopOpened()
            ->whereByValid()
            ->group('shop_id');


        $paginate = db()->table("({$query->fetchSql()->column('shop_id, count(id) as num')}) as tmp")
            ->order('num desc')
            ->paginate(['list_rows' => $pageSize, 'page' => $perPage]);

        $resultData = $paginate->each((function () use ($paginate, $userID) {
            $shopFetcher = \app\api\model\Shops::createIDFetcher(...array_column($paginate->items(), 'shop_id'));

            $coupons = \app\api\model\Coupon::newModelQuery()
                ->whereByValid()
                ->whereIn('shop_id', array_map(fn($item) => $item['shop_id'], $paginate->items()))
                ->order('start_time', 'asc')
                ->select();

            // 检查用户是否拥有指定的优惠券
            $userIsOwnCoupons = $userID
                ? MemberCoupon::userIsOwnCoupons($userID, ...array_column($coupons, 'id'))
                : [];

            return function (array $item) use ($shopFetcher, $coupons, $userIsOwnCoupons) {
                $shop = $shopFetcher->fetch($item['shop_id']);
                return [
                    'shop_id'     => $shop->id,
                    'shop_name'   => $shop->shop_name,
                    'shop_logo'   => url_format($shop->logo),
                    'coupon_list' => array_map(function (\app\api\model\Coupon $coupon) use ($userIsOwnCoupons) {
                        $data = array_merge(
                            $coupon->visible(['id', 'man_price', 'dec_price', 'num', 'shop_id'])->toArray(),
                            [
                                'start_time' => $coupon->getStartAt() ? $coupon->getStartAt()->format('Y-m-d') : '',
                                'end_time'   => $coupon->getExpireAt() ? $coupon->getExpireAt()->format('Y-m-d') : '',
                                'have'       => isset($userIsOwnCoupons[$coupon->id]) && $userIsOwnCoupons[$coupon->id] ? 1 : 0,
                            ]
                        );

                        // 金额格式化
                        return array_merge($data, moneyFormatAmounts(
                            array_intersect_key($data, array_flip(['man_price', 'dec_price']))
                        ));
                    }, array_values(array_filter((array)$coupons, fn(\app\api\model\Coupon $coupon) => $coupon->shop_id === $shop->id)))
                ];

            };
        })());

        datamsg(200, '获取优惠券信息成功', $resultData, false);
    }

    /**
     * 店铺优惠券列表
     * @param $shop_id ,类型为shop时必填
     * @param $page , 页码数
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @deprecated 废弃 前端没有调用
     */
    public function shopCouponList()
    {
        $needUserToken = input('post.token') ? 1 : 0;
        $tokenRes      = $this->checkToken($needUserToken);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }
        $userId = (int)$tokenRes['user_id'] ?: null;

        $perPage  = max((int)input('post.page'), 1);
        $pageSize = min(max((int)input('post.page_size', 10), 1), 100);

        $shopID = (int)input('post.shop_id') ?: null;

        $shop = (function () use ($shopID) {
            if (!$shopID) {
                datamsg(400, '缺少商家参数', ['status' => 400], false);
            }

            $shop = \app\api\model\Shops::fetchByID($shopID);
            if (!$shop || !$shop->isOpened()) {
                datamsg(400, '找不到相关商家信息', ['status' => 400], false);
            }

            return $shop;
        })();

        $paginate = \app\api\model\Coupon::newModelQuery()
            ->whereByValid()
            ->where('shop_id', $shopID)
            ->paginate(['list_rows' => $pageSize, 'page' => $perPage]);

        $resultData = $paginate->each((function () use ($paginate, $shop, $userId) {
            $userIsOwnCoupons = $userId
                ? MemberCoupon::userIsOwnCoupons($userId, ...array_column($paginate->items(), 'id'))
                : [];
            return function (\app\api\model\Coupon &$coupon) use ($shop, $userIsOwnCoupons) {
                $data = array_merge(
                    $coupon->visible(['id', 'man_price', 'dec_price', 'num', 'shop_id'])->toArray(),
                    [
                        'name'       => lang(\app\api\model\Coupon::COUPON_TYPE_NAME),
                        'start_time' => $coupon->getStartAt() ? $coupon->getStartAt()->format('Y-m-d') : '',
                        'end_time'   => $coupon->getExpireAt() ? $coupon->getExpireAt()->format('Y-m-d') : '',
                        'shop_name'  => $shop->shop_name,
                        'have'       => isset($userIsOwnCoupons[$coupon->id]) && $userIsOwnCoupons[$coupon->id] ? 1 : 0,
                    ]
                );

                // 金额格式化
                $coupon = array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['man_price', 'dec_price']))
                ));

                return $coupon;
            };
        })());

        datamsg(200, '获取优惠券信息成功', $resultData, false);
    }

    /**
     * 查询用户优惠券列表
     * @param $type，类型：1为未使用的，2为过期或已使用的
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function memberCouponList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $userID = (int)$tokenRes['user_id'];

        $type = (int)input('post.type/d') ?: 1;

        $memberCoupons = MemberCoupon::fetchUserListByValid($userID, $type === 1);

        $resultData = array_map((function () use ($memberCoupons) {
            $shopFetcher = \app\api\model\Shops::createIDFetcher(...array_map(fn(MemberCoupon $memberCoupon) => $memberCoupon->coupon->shop_id, $memberCoupons));

            return function (\app\api\model\MemberCoupon $memberCoupon) use ($shopFetcher) {
                $data = array_merge(
                    $memberCoupon->visible(['is_sy', 'user_id'])->toArray(),
                    $memberCoupon->coupon->visible(['id', 'man_price', 'dec_price', 'shop_id', 'start_time', 'end_time'])->toArray(),
                    [
                        'name'            => lang(\app\api\model\Coupon::COUPON_TYPE_NAME),
                        'shop_name'       => $shopFetcher->fetch($memberCoupon->coupon->shop_id)->shop_name,
                        'start_time_date' => $memberCoupon->coupon->getStartAt() ? $memberCoupon->coupon->getStartAt()->format('Y-m-d') : '',
                        'end_time_date'   => $memberCoupon->coupon->getExpireAt() ? $memberCoupon->coupon->getExpireAt()->format('Y-m-d') : '',
                    ]
                );

                switch (true) {
                    case $data['end_time'] - time() <= 2 * 24 * 3600:
                        $data['type'] = 3;
                        break;
                    default:
                        $data['type'] = 1;
                        break;
                }

                // 金额格式化
                return array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['man_price', 'dec_price']))
                ));
            };
        })(), $memberCoupons);

        datamsg(200, '获取优惠券信息成功', $resultData, false);
    }

    /**
     * 领取优惠券接口
     * @param $coupon_id ,优惠券ID
     * @param $shop_id ,店铺ID
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getcoupons()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }
        $userId = (int)$tokenRes['user_id'];

        $couponID = (int)input('post.coupon_id') ?: null;
        $shopID   = (int)input('post.shop_id') ?: null;

        if (!$couponID || !$shopID) {
            datamsg(400, '缺少参数', ['status' => 400], false);
        }

        // 开始事务
        Db::startTrans();
        try {
            $coupon = (function() use($couponID):\app\api\model\Coupon {
                /** @var \app\api\model\Coupon|null $coupon */
                $coupon = \app\api\model\Coupon::fetchByID($couponID);
                if (!$coupon || !$coupon->isValid()) {
                    Db::rollback();
                    datamsg(400, '找不到相关优惠券信息或已过期', ['status' => 400], false);
                }

                return $coupon;
            })();

            try {
                // 减少优惠券数量
                \app\api\model\Coupon::decrCouponNum($coupon->id);
            } catch (CouponNumNotEnoughException $e) {
                Db::rollback();
                datamsg(400, '优惠券已领完', ['status' => 400], false);
            }

            try {
                // 插入优惠券到用户优惠券表
                MemberCoupon::receiveCoupon($userId,$coupon->id, $shopID);
            } catch (MemberCouponUserAlreadyReceivedCouponException $e) {
                Db::rollback();
                datamsg(400, '该优惠券已领取，请勿重复领取', ['status' => 400], false);
            }

            // 提交事务
            Db::commit();
        } catch (\Exception $e) {
            // 出现异常回滚事务
            Log::notice($e);
            Db::rollback();
            datamsg(400, 'error，please try again!', ['status' => 400], false);
        }

        datamsg(200, '领券成功', ['status' => 200], false);
    }
}
