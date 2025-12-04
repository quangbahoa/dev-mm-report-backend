<?php

namespace app\api\model;

use app\internal\model\Coupon;
use app\internal\model\Exceptions\MemberCouponUserAlreadyReceivedCouponException;
use app\internal\model\traits\fetcher\IDFetcher;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\exception\DbException;
use think\model\relation\BelongsTo;

/**
 * 会员优惠券
 *
 * @property Coupon|null coupon
 */
final class MemberCoupon extends \app\internal\model\MemberCoupon
{
    use IDFetcher;

    const RELATION_COUPON = 'coupon';

    // 新增自动完成列表
    protected $insert = ['is_sy' => self::IS_USED_FALSE, 'usetime' => 0];

    /**
     * 关联 优惠券
     *
     * @return BelongsTo
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_id', 'id');
    }

    /**
     * @param int $userID
     * @param int $couponID
     * @param int $shopID
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws MemberCouponUserAlreadyReceivedCouponException
     * @throws ModelNotFoundException
     * @throws \think\exception\PDOException
     */
    public static function receiveCoupon(int $userID, int $couponID, int $shopID): void
    {
        $db = (new self)->db();
        $db->startTrans();
        try {
            // 检查用户是否已经领取过该优惠券
            $exists = (new self)->where('user_id', $userID)
                ->where('coupon_id', $couponID)
                ->lock(true)
                ->find();
            if ($exists) {
                throw new MemberCouponUserAlreadyReceivedCouponException();
            }

            // 插入新的会员优惠券记录
            self::create([
                'user_id'   => $userID,
                'coupon_id' => $couponID,
                'shop_id'   => $shopID,
            ]);

            $db->commit();
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * 使用优惠券
     *
     * @param int $id
     * @throws \Exception
     */
    public static function usageCoupon(int $id): void
    {
        $db = (new self)->db();
        $db->startTrans();
        try {
            $res = (new MemberCoupon)->where('id', $id)
                ->where('is_sy', self::IS_USED_FALSE)
                ->update([
                    'is_sy'   => self::IS_USED_TRUE,
                    'usetime' => time()
                ]);

            if ($res != 1) {
                throw new \Exception("coupon [${id}] usage failed");
            }
            $db->commit();
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * 获取用户优惠券列表
     *
     * @param int $userID
     * @param bool $valid
     * @return self[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchUserListByValid(int $userID, bool $valid = true): array
    {
        $alias = self::modelName();
        return (new self)->alias($alias)
            ->where('user_id', $userID)
            ->where(function (Query $query) use ($alias, $valid) {
                if ($valid) {
                    $query->where('is_sy', self::IS_USED_FALSE)
                        ->where(function (Query $query) use ($alias) {
                            $query->whereExists(
                                (new Coupon())->fetchSql()->whereByValid()->whereExp('id', "= `{$alias}`.`coupon_id`")->column('1')
                            );
                        });
                } else {
                    $query->where('is_sy', self::IS_USED_TRUE)
                        ->whereOr(function (Query $query) use ($alias) {
                            $query->whereNotExists(
                                (new Coupon())->fetchSql()->whereByValid()->whereExp('id', "= `{$alias}`.`coupon_id`")->column('1')
                            );
                        });
                }
            })
            ->select();
    }

    /**
     * 获取会员优惠券
     *
     * @param int $userID
     * @param int $id
     * @return self|null
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function fetchByUser(int $userID, int $id): ?self
    {
        return (new self)->where('user_id', $userID)
            ->where('id', $id)
            ->find();
    }

    /**
     * 获取多个会员优惠券
     * @param $userID
     * @param int ...$ids
     * @return self[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchUserListByIDs($userID, int ...$ids): array
    {
        return (new self)->where('user_id', $userID)
            ->whereIn('id', $ids)
            ->select();
    }

    /**
     * 获取用户在指定店铺上架的优惠券列表
     *
     * @param int $userID
     * @param int $shopID
     * @param bool $onSale
     * @param bool $containsUsed
     * @return self[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchUserListByShop(int $userID, int $shopID, bool $onSale = true, bool $containsUsed = true): array
    {
        $query = (new self)
            ->where('user_id', $userID)
            ->where('shop_id', $shopID);

        if ($onSale) {
            $alias = self::modelName();
            $query->alias($alias)
                ->where(function (Query $query) use ($alias) {
                    $query->whereExists(
                        Coupon::newModelQuery()->fetchSql()
                            /** @use Coupon::scopeByOnSale() */
                            ->byOnSale()
                            ->whereExp('id', "= `{$alias}`.`coupon_id`")
                            ->column('1')
                    );
                });
        }

        if (!$containsUsed) {
            $query->where('is_sy', self::IS_USED_FALSE);
        }

        return $query->order('id', 'desc')
            ->select();
    }

    /**
     * 获取用户在多个店铺上架的优惠券列表
     *
     * @param int $userID
     * @param int[] $shopIDs
     * @param bool $onSale
     * @param bool $containsUsed
     * @return self[]
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchUserListByShops(int $userID, array $shopIDs, bool $onSale = true, bool $containsUsed = true): array
    {
        $shopIDs = array_unique(array_map('intval', $shopIDs));
        if (empty($shopIDs)) {
            return [];
        }

        $query = (new self)
            ->where('user_id', $userID)
            ->whereIn('shop_id', $shopIDs);

        if ($onSale) {
            $alias = self::modelName();
            $query->alias($alias)
                ->where(function (Query $query) use ($alias) {
                    $query->whereExists(
                        Coupon::newModelQuery()->fetchSql()
                            /** @use Coupon::scopeByOnSale() */
                            ->byOnSale()
                            ->whereExp('id', "= `{$alias}`.`coupon_id`")
                            ->column('1')
                    );
                });
        }

        if (!$containsUsed) {
            $query->where('is_sy', self::IS_USED_FALSE);
        }

        return $query->order('id', 'desc')
            ->select();
    }

    /**
     * 检查用户是否拥有指定的优惠券
     *
     * 该方法通过接收用户ID和一个或多个优惠券ID作为参数，检查这些优惠券是否属于指定的用户
     * 它首先查询数据库以获取用户拥有的优惠券ID列表，然后将这些ID与提供的优惠券ID列表进行比较
     * 最终返回一个关联数组，键为优惠券ID，值为布尔值，表示用户是否拥有该优惠券
     *
     * @param int $userID 用户ID，用于标识用户
     * @param int ...$couponIDs 一个或多个优惠券ID，用于检查用户是否拥有这些优惠券
     * @return array 返回一个关联数组，每个优惠券ID对应一个布尔值，指示用户是否拥有该优惠券
     */
    public static function userIsOwnCoupons(int $userID, int ...$couponIDs): array
    {
        $ownCouponIDs = (new self)->where('user_id', $userID)
            ->whereIn('coupon_id', $couponIDs)
            ->column('coupon_id');

        return array_reduce($couponIDs, function (array $carry, int $couponID) use ($ownCouponIDs) {
            $carry[$couponID] = in_array($couponID, $ownCouponIDs);
            return $carry;
        }, []);
    }

    // 旧


    // public function coupon()
    // {
    //     return $this->hasOne('coupon');
    // }

    // public function getUnusedCouponsCount($userId)
    // {
    //     return $this->with(['coupon' => function ($query) {
    //         $query->where('end_time', '<=', time());
    //     }])->where('user_id', $userId)->count();
    // }

}
