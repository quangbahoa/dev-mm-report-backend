<?php
declare(strict_types=1);

namespace app\promotion\model;

use think\Model;

/**
 * @property int $id
 * @property int $coupon_id
 * @property int $user_id
 * @property int $is_sy
 * @property int $shop_id
 * @property int $addtime
 * @property int $usertime
 */
final class MemberCoupon extends Model
{
    protected $table = 'sp_member_coupon';
}