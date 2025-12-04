<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\traits\scopes\ShopAdminScope;
use think\Model;

/**
 * 商家管理员表
 * @property-read int $id
 * @property-read int $shop_id 商家ID
 * @property-read int $rz_pay 入驻保证金状态：0未缴纳，1待审核，2已缴纳，3缴纳失败
 * @property-read int $zy_pay 自营保证金状态：0未缴纳，1待审核，2已缴纳，3缴纳失败
 */
class ShopAdmin extends Model
{
    use ShopAdminScope;

    const RZ_PAY_UNPAID   = 0;
    const RZ_RAY_AUDITING = 1;
    const RZ_PAY_PAID     = 2;
    const RZ_PAY_FAILED   = 3;

    const ZY_PAY_UNPAID   = 0;
    const ZY_RAY_AUDITING = 1;
    const ZY_PAY_PAID     = 2;
    const ZY_PAY_FAILED   = 3;

    // 只读字段
    protected $readonly = ['id', 'shop_id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'shop_id' => 'integer', // 商家ID
        'rz_pay'  => 'integer', // 入驻保证金状态：0未缴纳，1待审核，2已缴纳，3缴纳失败
        'zy_pay'  => 'integer', // 自营保证金状态：0未缴纳，1待审核，2已缴纳，3缴纳失败
    ];

    /**
     * 是否缴纳了入驻保证金
     *
     * @return bool
     */
    public function isEntryDepositPaid(): bool
    {
        return $this->getAttr('rz_pay') === self::RZ_PAY_PAID;
    }

    /**
     * 是否缴纳了自营保证金
     *
     * @return bool
     */
    public function isSelfDepositPaid(): bool
    {
        return $this->getAttr('zy_pay') === self::ZY_PAY_PAID;
    }
}