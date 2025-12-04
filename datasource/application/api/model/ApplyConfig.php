<?php
declare(strict_types=1);

namespace app\api\model;

/**
 * 保证金配置
 * 入驻保证金、自营保证金
 */
final class ApplyConfig extends \app\internal\model\ApplyConfig
{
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
        static $applyConfigs = null;
        if ($applyConfigs === null) {
            $configs      = self::all();
            $applyConfigs = array_combine(array_column($configs, 'id'), $configs);
            unset($configs);
        }

        return $applyConfigs[$depositType] ?? null;
    }
}
