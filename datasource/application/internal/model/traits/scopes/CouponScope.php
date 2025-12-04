<?php
declare(strict_types=1);

namespace app\internal\model\traits\scopes;

use app\api\model\Shops;
use app\internal\model\Coupon;
use think\db\Query;

/**
 * 优惠券 查询范围
 * @phpstan-require-extends Coupon
 *
 * @method Query|static whereByValid() 有效 查询范围
 * @use static::scopeWhereByValid()
 *
 * @method static Query|static ByOnSale() 上架 查询范围
 * @use static::scopeByOnSale()
 *
 * @method static Query|static ByActiveTime(\DateTimeImmutable $currentDate = null) 有效时间 查询范围
 * @use static::scopeActiveByTime()
 *
 * @method static Query|static sortBySort() 排序 查询范围
 * @use static::scopeSortBySort() 排序 查询范围
 */
trait CouponScope
{

    /**
     * 有效(上架并且时间未过期) 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByValid(Query $query)
    {
        $this->scopeByOnSale($query);
        $this->scopeByActiveTime($query);
    }

    /**
     * 上架 查询范围
     *
     * @param Query $query
     * @param \DateTimeImmutable|null $currentDate
     * @return void
     */
    public function scopeByOnSale(Query $query, ?\DateTimeImmutable $currentDate = null)
    {
        $query->where('checked', Coupon::CHECKED_TRUE)
            ->where('onsale', Coupon::ONSALE_TRUE)
            ->where('is_recycle', Coupon::IS_RECYCLE_FALSE);
    }

    /**
     * 可用时间 查询范围
     *
     * @param Query $query
     * @param \DateTimeImmutable|null $currentDate
     * @return void
     */
    public function scopeByActiveTime(Query $query, ?\DateTimeImmutable $currentDate = null)
    {
        $currentDate = ($currentDate ?? new \DateTimeImmutable())->setTime(0,0);
        $query->where('start_time', '<=', $currentDate->getTimestamp())
            ->where('end_time', '>=', $currentDate->getTimestamp());
    }

    /**
     * 排序 查询范围
     * @param Query $query
     * @return void
     */
    public function scopeSortBySort(Query $query): void
    {
        $query->order('sort', 'asc')
            ->order('id', 'asc');
    }
}