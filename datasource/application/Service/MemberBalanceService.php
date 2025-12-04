<?php
declare(strict_types=1);

namespace app\Service;

use app\internal\model\BalanceRecord;
use app\internal\model\Exceptions\MemberInsufficientBalanceException;
use app\internal\model\Member;
use think\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Log;

class MemberBalanceService
{
    public function __construct() {}

    /**
     * 获取实例
     * @return self
     */
    public static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }

        return $instance;
    }

    /**
     * 提现
     *
     * @param int $memberID
     * @param int $withdrawID
     * @param float $amount
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws MemberInsufficientBalanceException
     * @throws ModelNotFoundException
     */
    public static function withdraw(int $memberID, int $withdrawID, float $amount): void
    {
        self::instance()->expend($memberID, $amount, BalanceRecord::TYPE_WITHDRAW, 'withdraw', $withdrawID);
    }

    /**
     * 订单消费
     *
     * @param int $memberID
     * @param int $orderZongID
     * @param float $orderAmount
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws MemberInsufficientBalanceException
     * @throws ModelNotFoundException
     */
    public static function orderConsume(int $memberID, int $orderZongID, float $orderAmount): void
    {
        self::instance()->expend($memberID, $orderAmount, BalanceRecord::TYPE_CONSUME, 'order_zong', $orderZongID);
    }

    /**
     * 订单退款
     *
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function afterSaleRefund(int $memberID, int $afterSaleID, float $amount): void
    {
        self::instance()->income($memberID, $amount, BalanceRecord::TYPE_REFUND, 'order_after_sale', $afterSaleID);
    }

    /**
     * 收入
     * @param int $memberID
     * @param float $amount
     * @param int $type
     * @param string $table
     * @param int $tableID
     * @param string $ip
     * @param int $adminId
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function income(int $memberID, float $amount, int $type, string $table, int $tableID, $ip = '', $adminId = 0)
    {
        Db::startTrans();
        try {
            /** @var Member|null $member */
            $member = (new Member())->lock(true)->find($memberID);
            if (!$member) {
                Db::rollback();
                throw new \InvalidArgumentException('user not exists');
            }

            $balance = $member->balance;

            $member->incrBalance($amount);
            $member->save();

            $newBalance = $member->getBalance();

            // 记录流水
            BalanceRecord::addRecord($memberID, $amount, $balance, $newBalance, BalanceRecord::STATUS_INCOME, $type, $table, $tableID, $ip, $adminId);

            Db::commit();
        } catch (\Exception $e) {
            Log::error($e);
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 支出
     * @param int $memberID
     * @param float $amount
     * @param int $type
     * @param string $table
     * @param int $tableID
     * @param string $ip
     * @param int $adminId
     * @throws DataNotFoundException
     * @throws DbException
     * @throws MemberInsufficientBalanceException
     * @throws ModelNotFoundException
     */
    public function expend(int $memberID, float $amount, int $type, string $table, int $tableID, $ip = '', $adminId = 0): void
    {
        Db::startTrans();
        try {
            /** @var Member|null $member */
            $member = (new Member())->lock(true)->find($memberID);
            if (!$member) {
                Db::rollback();
                throw new \InvalidArgumentException('user not exists');
            }

            $balance = $member->balance;

            $member->decrBalance($amount);
            $member->save();

            $newBalance = $member->getBalance();

            // 记录流水
            BalanceRecord::addRecord($memberID, $amount, $balance, $newBalance, BalanceRecord::STATUS_EXPEND, $type, $table, $tableID, $ip, $adminId);

            Db::commit();
        } catch (\Exception $e) {
            Log::error($e);
            Db::rollback();
            throw $e;
        }
    }
}
