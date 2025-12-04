<?php
declare(strict_types=1);

namespace app\internal\money;

/**
 * 百分比分配器
 */
final class allocator
{
    private float    $fundAmount;
    private float    $allocationCapAmount;
    private int      $allocationTimes;
    private Currency $currency;
    private int      $usedTimes       = 0;
    private float    $allocatedAmount = 0;

    public function __construct(float $fundAmount, float $allocationCapAmount, int $allocationTimes, Currency $currency)
    {
        $fundAmount          = $currency->convertPrecision($fundAmount);
        $allocationCapAmount = $currency->convertPrecision($allocationCapAmount);

        if ($fundAmount < 0 || $allocationCapAmount < 0 || $allocationTimes <= 0) {
            throw new \InvalidArgumentException('invalid argument.');
        }

        $this->fundAmount          = $fundAmount;
        $this->allocationCapAmount = $allocationCapAmount;
        $this->allocationTimes     = $allocationTimes;
        $this->currency            = $currency;
    }

    /**
     * 根据请求的金额分配资金
     *
     * 此函数尝试从可用资金中分配指定金额如果请求的金额小于0，则抛出异常
     * 如果分配成功，返回实际分配的金额；如果资金不足或分配失败，返回0.00
     *
     * @param float $requestedAmount 请求分配的金额
     * @return float 实际分配的金额
     * @throws \InvalidArgumentException 如果请求的金额小于0
     * @throws \RuntimeException 如果分配失败，例如没有剩余分配次数但账户内仍有未分配的余额
     */
    public function allocate(float $requestedAmount): float
    {
        if ($requestedAmount < 0) {
            throw new \InvalidArgumentException('invalid argument.');
        }

        $currentTimes = $this->incrUsedTimes();

        $requestedAmount = $this->currency->convertPrecision($requestedAmount);

        if ($requestedAmount === 0.00) {
            // 不允许出现没有次数时，还有余额
            if ($this->availableTimes() === 0 && $this->fundBalance() > 0) {
                throw new \RuntimeException('Allocation failed, no remaining allocation times, but there is still unallocated balance in the account');
            }

            return 0.00;
        }

        if ($this->fundBalance() === 0.00) {
            return 0.00;
        }

        // 当余额小于等于最小可分配金额时，先到先得
        if ($this->isFundBalanceEqualToMinUnit()) {
            return $this->getAndClearFundBalance();
        }

        // 已经是最后一次了，返回当前余额
        if ($this->isLastTimes($currentTimes)) {
            return $this->getAndClearFundBalance();
        }

        // 扣款
        $deductedAmount = $this->calculateDeductedAmount($requestedAmount);

        // 更新当前余额
        $this->incrAllocatedAmount($deductedAmount);

        // 返回实际扣除的金额
        return $deductedAmount;
    }

    /**
     * 计算扣款金额
     *
     * @param float $requestedAmount
     * @return float
     */
    private function calculateDeductedAmount(float $requestedAmount): float
    {
        // 计算百分比例
        $rate = $requestedAmount / $this->allocationCapAmount;

        // 扣款
        return (float)bcmul((string)$this->fundAmount, (string)$rate, $this->scale());
    }

    /**
     * 判断 资金余额是否等于货币的最小分配单位
     * @return bool
     */
    public function isFundBalanceEqualToMinUnit(): bool
    {
        return $this->fundBalance() === $this->currency->unitAmount();
    }

    /**
     * 获取当前可用次数
     *
     * @return int
     */
    public function availableTimes(): int
    {
        return $this->allocationTimes - $this->usedTimes;
    }

    /**
     * 增加已使用次数，并返回当前次数
     *
     * @return int
     */
    private function incrUsedTimes(): int
    {
        $currentTimes = $this->usedTimes + 1;
        if ($currentTimes > $this->allocationTimes) {
            throw new \RuntimeException('no available allocation times remaining.');
        }

        $this->usedTimes++;

        return $currentTimes;
    }

    /**
     * 判断是否是最后一次
     *
     * @param int $times
     * @return bool
     */
    private function isLastTimes(int $times): bool
    {
        return $times === $this->allocationTimes;
    }

    /**
     * 获取当前余额
     *
     * @return float
     */
    public function fundBalance(): float
    {
        return (float)bcsub((string)$this->fundAmount, (string)$this->allocatedAmount, $this->scale());
    }

    /**
     * 增加已分配金额
     *
     * @param float $amount
     * @return void
     */
    private function incrAllocatedAmount(float $amount): void
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('The amount must be a positive number.');
        }

        // 检查是否满足分配条件
        if ($this->fundBalance() < $amount) {
            throw new \RuntimeException('Insufficient fund balance');
        }

        $this->allocatedAmount = (float)bcadd((string)$this->allocatedAmount, (string)$amount, $this->scale());
    }

    /**
     * 获取并清空 当前余额
     *
     * @return float
     */
    private function getAndClearFundBalance(): float
    {
        $balance               = $this->fundBalance();
        $this->allocatedAmount = $this->fundAmount;
        return $balance;
    }

    /**
     * @return int
     */
    private function scale(): int
    {
        return $this->currency->scale();
    }
}

