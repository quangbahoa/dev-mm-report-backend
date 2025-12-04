<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Model;

/**
 * 保证金配置
 * 入驻保证金、自营保证金
 *
 * @property int $id ID
 */
class ApplyConfig extends Model
{
    // 入驻保证金
    const DEPOSIT_TYPE_ENTER_ID = 1;

    // 自营保证金
    const DEPOSIT_TYPE_SELF_ID = 2;

    const STATUS_OFF = 0;
    const STATUS_ON  = 1;

    // 只读字段
    protected $readonly = [
        'id'
    ];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'title'   => 'string', // 名称
        'amount'  => 'float',  // 金额
        'account' => 'string', // 收款账号
        'bank'    => 'string', // 开户银行
        'name'    => 'string', // 开户姓名
        'remarks' => 'string', // 说明
        'status'  => 'integer' // 状态:0:关闭;1:开启;
    ];

    /**
     * 是否 需要保证金
     * @return bool
     */
    public function isDepositRequired(): bool
    {
        if ($this->getAttr('status') !== self::STATUS_ON) {
            return false;
        }

        if ($this->getAttr('amount') <= 0) {
            return false;
        }

        return true;
    }

    /**
     * 是否 需要入驻保证金
     *
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws DataNotFoundException
     */
    public static function entryDepositRequired(): bool
    {
        $entryApplyConfig = static::getApplyConfigByDepositType(self::DEPOSIT_TYPE_ENTER_ID);

        if ($entryApplyConfig === null) {
            return false;
        }

        return $entryApplyConfig->isDepositRequired();
    }

    /**
     * 是否 需要自营保证金
     *
     * @return bool
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function selfDepositRequired(): bool
    {
        $selfApplyConfig = static::getApplyConfigByDepositType(self::DEPOSIT_TYPE_SELF_ID);

        if ($selfApplyConfig === null) {
            return false;
        }

        return $selfApplyConfig->isDepositRequired();
    }

    /**
     * 根据保证金类型获取
     *
     * @param int $depositType
     * @return static|null
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    protected static function getApplyConfigByDepositType(int $depositType): ?self
    {
        $configs      = self::all();
        $applyConfigs = array_combine(array_column($configs, 'id'), $configs);
        return $applyConfigs[$depositType] ?? null;
    }
}
