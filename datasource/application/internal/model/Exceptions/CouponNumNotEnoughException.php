<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

/**
 * 优惠券数量不足异常
 */
final class CouponNumNotEnoughException extends \Exception
{
    public function __construct()
    {
        parent::__construct("coupon num is not enough");
    }
}