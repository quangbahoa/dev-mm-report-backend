<?php
declare(strict_types=1);

namespace app\internal\model;

use think\Model;

/**
 * 用户余额记录 基础模型
 *
 * @property-read int $id ID
 * @property-read int $uid 用户ID
 */
class BalanceRecord extends Model
{
    const DEFAULT_IP       = '';
    const DEFAULT_ADMIN_ID = 0;

    const STATUS_INCOME = 1;  // 收入
    const STATUS_EXPEND = 2;  // 支出

    const TYPE_COMMISSION      = 1; // 佣金
    const TYPE_REFUND          = 2; // 退款
    const TYPE_CONSUME         = 3; // 消费
    const TYPE_WITHDRAW        = 4; // 提现
    const TYPE_ADMIN           = 5; // 后台
    const TYPE_WITHDRAW_REJECT = 6; // 提现驳回
    const TYPE_WITHDRAW_FAILED = 7; // 提现打款失败
    const TYPE_SEND_TIMEOUT    = 8; // 超时发货退款

    // 新增自动完成列表
    protected $insert = [
        'ip'       => self::DEFAULT_IP,
        'admin_id' => self::DEFAULT_ADMIN_ID,
    ];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;
    // 创建时间字段
    protected $createTime = 'create_time';
    // 更新时间字段
    protected $updateTime = false;


    // 只读字段
    protected $readonly = [
        'id', 'uid', 'amount', 'old_balance', 'new_balance', 'status', 'type', 'table', 'table_id', 'ip', 'admin_id', 'create_time',
    ];

    // 字段类型或者格式转换
    protected $type = [
        'id'          => 'integer', // ID
        'uid'         => 'integer', // 用户ID
        'amount'      => 'float',   // 变更金额
        'old_balance' => 'float',   // 原余额(变更前余额)
        'new_balance' => 'float',   // 新余额(变更后余额)
        'status'      => 'integer', // 状态:1:收入;2:支出;
        'type'        => 'integer', // 类型:1:佣金;2:退款;3:消费;4:提现;5:后台;6提现驳回;7提现打款失败;8超时发货退款
        'table'       => 'string',  // 来源表
        'table_id'    => 'integer', // 来源表ID
        'ip'          => 'string',  // 后台操作IP
        'admin_id'    => 'integer', // 后台操作管理员
        'create_time' => 'integer', // 创建时间
    ];

    /**
     * 添加记录
     * @param int $uid
     * @param float $amount
     * @param float $oldBalance
     * @param float $newBalance
     * @param int $status
     * @param int $type
     * @param string $table
     * @param int $tableID
     * @param string $ip
     * @param int $adminId
     * @return void
     */
    public static function addRecord(int $uid, float $amount, float $oldBalance, float $newBalance, int $status, int $type, string $table, int $tableID, string $ip = '', int $adminId = 0)
    {
        $record = new static([
            'uid'         => $uid,
            'amount'      => $amount,
            'old_balance' => $oldBalance,
            'new_balance' => $newBalance,
            'status'      => $status,
            'type'        => $type,
            'table'       => $table,
            'table_id'    => $tableID,
            'ip'          => $ip,
            'admin_id'    => $adminId,
        ]);

        $record->save();
    }
}
