<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

final class MemberCouponUserAlreadyReceivedCouponException extends \Exception
{
    protected $message = 'user has already received this coupon';
}