<?php
declare(strict_types=1);

namespace app\internal\model;

use app\internal\model\Exceptions\OrderNumberGenerationException;
use app\internal\model\Exceptions\WithdrawMemberExceedsMonthlyLimitException;
use app\internal\model\Exceptions\WithdrawMinimumAmountException;
use app\internal\model\traits\OrderNumberGenerator;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Model;

/**
 * 用户提现明细 基础模型
 * @property-read int $id
 * @property-read int $user_id 用户id
 * @property-read string $tx_number 提现单号
 * @property-read int $amount 提现金额
 * @property-read string $cash_currency_symbol 提现币种
 * @property-read float $cash_currency_amount 提现货币金额
 * @property-read int $create_time 提现时间
 * @property-read int $checked 状态：0：待审批  1：已审核 2:审核未通过
 * @property-read int $complete 状态：0：待打款 1：打款成功 2：打款不成功
 * @property-read int $wtime 打款完成时间
 * @property-read int card_id 银行卡 ID
 * @property-read string $card_number 银行卡号
 * @property-read string $bank_name 银行名称
 * @property-read string $zs_name 真实姓名
 * @property-read string $remarks 打款失败原因
 * @property-read int $type 提现类型：1-余额提现
 * @property-read int $pay_type 收款方式：1-银行卡
 */
class Withdraw extends Model
{
    use OrderNumberGenerator;

    const ORDER_NUMBER_PREFIX = 'TX';

// CREATE TABLE `sp_withdraw` (
// `id` int unsigned NOT NULL AUTO_INCREMENT,
// `tx_number` varchar(100) NOT NULL COMMENT '提现单号',
// `amount` decimal(15,2) NOT NULL COMMENT '提现金额',
// `cash_currency_symbol` varchar(10) DEFAULT '' COMMENT '提现货币',
// `cash_currency_amount` decimal(15,2) DEFAULT '0.00' COMMENT '提现货币金额',
// `create_time` int unsigned NOT NULL COMMENT '提现时间',
// `checked` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '状态：0：待审批  1：已审核 2:审核未通过',
// `complete` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '0：待打款 1：打款成功 2：打款不成功',
// `user_id` int unsigned NOT NULL COMMENT '用户id',
// `card_number` varchar(50) DEFAULT NULL COMMENT '银行卡号',
// `zs_name` varchar(20) DEFAULT NULL COMMENT '真实姓名',
// `bank_name` varchar(50) DEFAULT NULL COMMENT '银行名称',
// `card_id` int DEFAULT '0' COMMENT '银行卡 ID',
// `remarks` varchar(150) DEFAULT NULL COMMENT '打款失败原因',
// `wtime` int unsigned DEFAULT NULL COMMENT '打款完成时间',
// `type` tinyint unsigned DEFAULT NULL COMMENT '提现类型：1-余额提现',
// `pay_type` tinyint(1) DEFAULT '1' COMMENT '收款方式：1-银行卡',
// PRIMARY KEY (`id`),
// UNIQUE KEY `tx_number` (`tx_number`)
// ) ENGINE=InnoDB AUTO_INCREMENT=120 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='用户提现明细';
    const CHECKED_WAIT = 0; // 待审核
    const CHECKED_PASS = 1; // 审核通过
    const CHECKED_FAIL = 2; // 审核不通过

    const COMPLETE_WAIT    = 0; // 待打款
    const COMPLETE_SUCCESS = 1; // 打款成功
    const COMPLETE_FAIL    = 2; // 打款不成功

    // 只读字段
    protected $readonly = ['id', 'order_number', 'user_id', 'total_price', 'addtime'];

    // 新增自动完成列表
    protected $insert = ['tx_number', 'type' => 1, 'pay_type' => 1];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = true;

    // 更新时间字段
    protected $updateTime = false;

    protected $type = [
        'id'                   => 'integer',
        'user_id'              => 'integer',
        'tx_number'            => 'string',
        'amount'               => 'float',
        'cash_currency_symbol' => 'string',
        'cash_currency_amount' => 'float',
        'create_time'          => 'timestamp',
        'checked'              => 'integer',
        'complete'             => 'integer',
        'wtime'                => 'timestamp',
        'card_id'              => 'integer',
        'card_number'          => 'string',
        'bank_name'            => 'string',
        'zs_name'              => 'string',
        'remarks'              => 'string',
        'type'                 => 'integer',
        'pay_type'             => 'integer',
    ];

    /**
     * 订单号 设置器
     *
     * @param string|null $value
     * @return string
     * @throws OrderNumberGenerationException
     */
    protected function setTxNumberAttr(?string $value): string
    {
        return empty($value) ? self::generateOrderNumber('tx_number', self::ORDER_NUMBER_PREFIX) : $value;
    }

    /**
     * 金额 设置器
     *
     * @param float|null $value
     * @return float
     */
    protected function setAmountAttr(?float $value): float
    {
        $value = (float)$value;
        if ($value < 0) {
            throw new \InvalidArgumentException('amount must be greater than 0');
        }

        return $value;
    }

    /**
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     */
    public static function monthWithdrawMaxTimes(): int
    {
        return (int)Config::getValueByEName(Config::E_NAME_KEY_BALANCE_WITHDRAW_MAX_NUMBER);
    }

    /**
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     * @throws WithdrawMemberExceedsMonthlyLimitException
     */
    public static function checkMonthWithdrawTimes(int $userID)
    {
        $withdrawCount         = (new \app\api\model\Withdraw)
            ->where('user_id', $userID)
            ->where('checked', '<>', self::CHECKED_FAIL)
            ->where('complete', '<>', self::COMPLETE_FAIL)
            ->whereTime('create_time', 'm')
            ->count();
        $monthWithdrawMaxTimes = self::monthWithdrawMaxTimes();

        if ($withdrawCount >= $monthWithdrawMaxTimes) {
            throw new WithdrawMemberExceedsMonthlyLimitException($monthWithdrawMaxTimes);
        }
    }

    /**
     * @return float
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function minWithdrawAmount(): float
    {
        return (float)Config::getValueByEName(Config::E_NAME_KEY_BALANCE_WITHDRAW_MIN_AMOUNT);
    }

    /**
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     * @throws WithdrawMinimumAmountException
     */
    public static function checkMinWithdrawAmount(float $amount)
    {
        $minWithdrawAmount = self::minWithdrawAmount();
        if ($amount < $minWithdrawAmount) {
            throw new WithdrawMinimumAmountException($minWithdrawAmount);
        }
    }
}