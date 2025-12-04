<?php
declare(strict_types=1);

namespace app\Service;

use app\internal\model\BankCard;
use app\internal\model\Exceptions\WithdrawMemberExceedsMonthlyLimitException;
use app\internal\model\Exceptions\WithdrawMinimumAmountException;
use app\internal\model\Member;
use app\internal\model\Withdraw;
use app\Service\Exceptions\BankCardNotExistsException;
use app\Service\Exceptions\MemberInsufficientBalanceException;
use app\Service\Exceptions\MemberNotExistsException;
use think\exception\DbException;
use function app\internal\moneyCurrency;

class WithdrawService
{
    private function __construct() {}

    /**
     * 获取实例
     * @return self
     */
    private static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }

        return $instance;
    }

    /**
     * @param int $userID
     * @param float $amount
     * @param int $card_id
     * @return Withdraw
     * @throws BankCardNotExistsException
     * @throws DbException
     * @throws MemberInsufficientBalanceException
     * @throws MemberNotExistsException
     * @throws WithdrawMemberExceedsMonthlyLimitException
     * @throws WithdrawMinimumAmountException
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public static function withdraw(int $userID, float $amount, int $card_id): Withdraw
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('invalid amount');
        }

        $service = self::instance();
        $card    = $service->getBankCard($card_id);

        // 检查余额是否充足
        $service->checkMemberBalance($userID, $amount);
        // 检查用户提现次数
        Withdraw::checkMonthWithdrawTimes($userID);
        // 检查用户提现金额是否满足最低提现金额
        Withdraw::checkMinWithdrawAmount($amount);

        $withdraw = Withdraw::create([
            'user_id'              => $userID,
            'amount'               => $amount,
            'card_id'              => $card_id,
            'bank_name'            => $card->bank_name,
            'card_number'          => $card->card_number,
            'zs_name'              => $card->name,
            'cash_currency_symbol' => moneyCurrency()->symbol(),
            'cash_currency_amount' => $amount,
        ]);

        return $withdraw;
    }

    /**
     * @param int $card_id
     * @return BankCard
     * @throws BankCardNotExistsException
     * @throws DbException
     */
    private function getBankCard(int $card_id): BankCard
    {
        $bankCard = BankCard::fetchByID($card_id);
        if ($bankCard === null) {
            throw new BankCardNotExistsException($card_id);
        }
        return $bankCard;
    }

    /**
     * 检查用户余额是否充足
     *
     * @throws DbException
     * @throws MemberNotExistsException
     * @throws MemberInsufficientBalanceException
     */
    private function checkMemberBalance(int $userID, float $amount): void
    {
        $member = Member::fetchByID($userID);
        if ($member === null) {
            throw new MemberNotExistsException($userID);
        }

        if (!$member->isBalanceSufficient($amount)) {
            throw new MemberInsufficientBalanceException($userID, $member->balance);
        }
    }
}