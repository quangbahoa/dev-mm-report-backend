<?php

namespace app\supplierapi\model;

use think\Model;

class UserWithdraw extends Model
{
    public const CHECKED_CONFIRMED     = 0; // 待审核
    public const CHECKED_APPROVED      = 1; // 审核通过
    public const CHECKED_REJECTED      = 2; // 审核未通过
    public const CHECKED_SUBMITTED     = 3; // 已提交

    // 状态码映射
    public const CHECKED_STATUS = [
        self::CHECKED_CONFIRMED => '待审核',
        self::CHECKED_APPROVED  => '审核通过',
        self::CHECKED_REJECTED  => '审核未通过',
        self::CHECKED_SUBMITTED => '已提交',
    ];

    /**
     * 获取状态名称
     *
     * @param int $status
     * @return string
     */
    public static function getCheckedStatusText(int $status)
    {
        return self::CHECKED_STATUS[$status] ?? '';
    }
}
