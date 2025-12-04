<?php
declare(strict_types=1);

namespace app\internal\model\traits\scopes;

use app\internal\model\ShopAdmin;
use think\db\Query;

/**
 * 店铺 查询范围
 * @phpstan-require-extends ShopAdmin
 *
 * @method Query|static whereBySelfDepositPaid(bool $paid = true) 缴纳了自营保证金 查询范围
 * @use static::scopeWhereBySelfDepositPaid()
 *
 * @method Query|static whereByEntryDepositPaid() 缴纳了入驻保证金 查询范围
 * @use static::scopeWhereByEntryDepositPaid()
 */
trait ShopAdminScope
{
    /**
     * 缴纳了自营保证金 查询范围
     *
     * @param Query $query
     * @param bool $paid
     * @return void
     */
    public function scopeWhereBySelfDepositPaid(Query $query, bool $paid = true)
    {
        $query->where('zy_pay', $paid ? '=' : '<>', ShopAdmin::ZY_PAY_PAID);
    }

    /**
     * 缴纳了入驻保证金 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByEntryDepositPaid(Query $query)
    {
        $query->where('rz_pay', ShopAdmin::RZ_PAY_PAID);
    }
}