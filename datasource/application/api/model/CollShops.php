<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\traits\NewModelQuery;

/**
 * 店铺关注
 *
 * @property int $id ID
 * @property int $user_id 用户ID
 * @property int $shop_id 店铺ID
 *
 * @package app\api\model
 */
final class CollShops extends \app\internal\model\CollShops
{
    use NewModelQuery;

    /**
     * 用户是否关注店铺
     *
     * @param int $userID
     * @param int ...$shopIDs
     * @return array<int, bool>
     */
    public static function userIsFollowShops(int $userID, int ...$shopIDs): array
    {
        $followShopIDs = (new self)
            ->where('user_id', $userID)
            ->whereIn('shop_id', $shopIDs)
            ->column('shop_id');

        return array_reduce($shopIDs, function ($carry, $shopID) use ($followShopIDs) {
            $carry[$shopID] = in_array($shopID, $followShopIDs);
            return $carry;
        }, []);
    }

    /**
     * 用户是否关注店铺
     *
     * @param int $shopId
     * @param int $userId
     * @return bool
     * @throws \think\Exception
     */
    public static function userIsFollowShop(int $userId, int $shopId): bool
    {
        return (bool)self::where('shop_id', $shopId)->where('user_id', $userId)->value(1);
    }
}
