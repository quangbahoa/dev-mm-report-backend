<?php
declare(strict_types=1);

namespace app\internal\model\traits\scopes;

use app\internal\model\Order;
use think\db\Query;

/**
 * 订单 查询范围
 * @phpstan-require-extends Order
 *
 * @method Query|static whereByShow(bool $isShow = true) 是否显示 查询范围
 * @see static::scopeWhereByShow()
 *
 * @method Query|static whereByTimeOutUnpaid() 超时未付款 查询范围
 * @see static::scopeWhereByTimeOutUnpaid()
 *
 * @method Query|static whereByOrderNumberLike(array $orderNumbers) 订单号like 查询范围
 * @see static::scopeWhereByOrderNumberLike()
 *
 * @method Query|static sortByAddTime(bool $desc = true) 添加时间排序 查询范围
 * @see static::scopeSortByAddTime()
 *
 * @method Query|static sortByPayTime(bool $desc = true) 付款时间排序 查询范围
 * @see static::scopeSortByPayTime()
 *
 * @method Query|static sortByShippingTime(bool $desc = true) 发货时间排序 查询范围 查询范围
 * @see static::scopeSortByShippingTime()
 *
 * @method Query|static sortByReceivedTime(bool $desc = true) 收货时间排序 查询范围
 * @see static::scopeSortByReceivedTime()
 */
trait OrderScope
{
    /**
     * 订单号like 查询范围
     *
     * @param Query $query
     * @param array $orderNumbers
     * @return void
     */
    public function scopeWhereByOrderNumberLike(Query $query, array $orderNumbers): void
    {
        $orderNumbers = array_filter($orderNumbers, function (string $orderNumber) {
            $orderNumber = trim($orderNumber);
            return !empty($orderNumber);
        });

        if (!empty($orderNumbers)) {
            $query->where(function (Query $query) use ($orderNumbers) {
                foreach ($orderNumbers as $orderNumber) {
                    $query->whereOr('ordernumber', 'like', '%' . $orderNumber . '%');
                }
            });
        }
    }

    /**
     * 超时未付款 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByTimeOutUnpaid(Query $query): void
    {
        $query->where('state', Order::STATE_UNPAID)
            ->whereRaw('time_out', '<', time());
    }

    /**
     * 是否显示 查询范围
     * @param Query $query
     * @param bool $isShow
     * @return void
     */
    public function scopeWhereByShow(Query $query, bool $isShow = true): void
    {
        $query->where('is_show', $isShow ? Order::IS_SHOW_DISPLAY : Order::IS_SHOW_DELETE);
    }

    /**
     * 添加时间排序 查询范围
     * @param Query $query
     * @param bool $desc
     * @return void
     */
    public function scopeSortByAddTime(Query $query, bool $desc = true): void
    {
        $query->order('addtime', $desc ? 'desc' : 'asc');
    }

    /**
     * 支付时间排序 查询范围
     *
     * @param Query $query
     * @param bool $desc
     * @return void
     */
    public function scopeSortByPayTime(Query $query, bool $desc = true)
    {
        $query->order('pay_time', 'desc');
    }

    /**
     * 发货时间排序 查询范围
     * @param Query $query
     * @param bool $desc
     * @return void
     */
    public function scopeSortByShippingTime(Query $query, bool $desc = true): void
    {
        $query->order('fh_time', $desc ? 'desc' : 'asc');
    }

    /**
     * 收货时间排序 查询范围
     *
     * @param Query $query
     * @param bool $desc
     * @return void
     */
    public function scopeSortByReceivedTime(Query $query, bool $desc = true): void
    {
        $query->order('coll_time', $desc ? 'desc' : 'asc');
    }
}