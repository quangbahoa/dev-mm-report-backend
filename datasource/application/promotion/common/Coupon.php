<?php
declare(strict_types=1);

namespace app\promotion\common;

use app\promotion\model\MemberCoupon;
use think\Log;

final class Coupon
{
    private function __construct()
    {
    }

    public static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }
        return $instance;
    }

    public function getCouponsByIds(int ...$ids): array
    {
        if (count($ids) === 0) {
            return [];
        }
        return \app\promotion\model\Coupon::all($ids);
    }

    /**
     * @param int $couponID
     * @param int $userID
     * @return MemberCoupon|null
     */
    public function issueTo(int $couponID, int $shopID, int $userID): ?MemberCoupon
    {
        // $coupon = \app\promotion\model\Coupon::get($couponID);
        // if ($coupon === null) {
        //     Log::error('优惠券不存在');
        //     return null;
        // }

        $memberCoupon            = new MemberCoupon();
        $memberCoupon->coupon_id = $couponID;
        $memberCoupon->shop_id   = $shopID;
        $memberCoupon->user_id   = $userID;
        $memberCoupon->addtime   = time();
        $memberCoupon->save();
        return $memberCoupon;
    }
}