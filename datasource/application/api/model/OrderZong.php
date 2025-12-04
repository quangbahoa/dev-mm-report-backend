<?php
declare(strict_types=1);

namespace app\api\model;

use app\internal\model\traits\fetcher\IDFetcher;
use app\internal\model\traits\NewModelQuery;
use think\db\Query;
use think\model\relation\HasMany;

/**
 * 总订单
 *
 * @method Query|static byPaid(bool $paid = true) 是否支付 查询查询范围
 * @property Order[] $orders
 * @see static::scopeByPaid()
 */
final class OrderZong extends \app\internal\model\OrderZong
{
    use IDFetcher, NewModelQuery;

    const RELATION_ORDERS = 'orders';

    /**
     * 订单 一对多
     * @return HasMany
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'zong_id', 'id');
    }

    /**
     * 是否支付 查询器
     *
     * @param Query $query
     * @param bool $paid
     * @return void
     */
    public function scopeByPaid(Query $query, bool $paid = true)
    {
        $query->where('state', $paid ? '=' : '<>', self::STATE_PAID);
    }

    /**
     * 根据订单号获取 用户订单
     * @param int $userID
     * @param string $orderNumber
     * @return self|null
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public static function fetchUserByOrderNumber(int $userID, string $orderNumber): ?self
    {
        return (new OrderZong)->where('user_id', $userID)
            ->where('order_number', $orderNumber)
            ->find();
    }

    /**
     * 设置 订单总价
     *
     * @param float $totalPrice
     * @return void
     */
    public function setTotalPrice(float $totalPrice): void
    {
        $this->setAttr('total_price', $totalPrice);
    }

    /**
     * 设置 支付超时时间
     *
     * @param int $seconds
     * @return void
     * @throws Exception
     */
    public function setPayTimeoutSeconds(int $seconds): void
    {
        if ($seconds <= 0) {
            throw new \InvalidArgumentException('payment timeout must be greater than 0');
        }
        $this->setAttr('time_out', time() + $seconds);
    }

    /**
     * 判断 会员是否只购买过一次
     *
     * @param int $userID
     * @return bool
     * @throws \think\Exception
     */
    public static function memberOnlyOnePaid(int $userID): bool
    {
        return (new OrderZong)->where('user_id', $userID)
                ->where('state', 1)
                ->count() === 1;
    }
}
